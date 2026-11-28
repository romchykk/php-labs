<?php
/**
 * profiler.php — профілювання запиту (ПР №7, кроки 1 і 3)
 *
 * - QueryCounter / CountingPDO / CountingStatement — лічильник SQL-запитів:
 *   рахуються всі query(), exec() і execute() підготовлених запитів.
 * - sendProfileHeaders() — додає до відповіді заголовки з метриками
 *   і пише той самий рядок у error_log.
 */

declare(strict_types=1);

final class QueryCounter
{
    public static int $count = 0;
}

final class CountingStatement extends PDOStatement
{
    // PDO вимагає, щоб конструктор класу-statement не був публічним
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        QueryCounter::$count++;
        return parent::execute($params);
    }
}

final class CountingPDO extends PDO
{
    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null)
    {
        parent::__construct($dsn, $username, $password, $options);
        // Усі prepare() повертатимуть CountingStatement, тож execute() буде пораховано
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [CountingStatement::class, []]);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        QueryCounter::$count++;
        return $fetchMode === null
            ? parent::query($query)
            : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        QueryCounter::$count++;
        return parent::exec($statement);
    }
}

/**
 * Заголовки з метриками. Викликати перед echo відповіді.
 * Час рахується від REQUEST_START (визначається в api.php перед маршрутизацією).
 */
function sendProfileHeaders(): void
{
    $elapsedMs  = (microtime(true) - (defined('REQUEST_START') ? REQUEST_START : $_SERVER['REQUEST_TIME_FLOAT'])) * 1000;
    // true — пам'ять, виділена PHP у системи (блоками по 2 МБ, тому часто рівно 2.00)
    $peakRealMb = memory_get_peak_usage(true) / 1024 / 1024;
    // false — реально використана скриптом, точніше показує різницю
    $peakUsedMb = memory_get_peak_usage(false) / 1024 / 1024;

    header('X-SQL-Queries: ' . QueryCounter::$count);
    header(sprintf('X-Exec-Time-Ms: %.2f', $elapsedMs));
    header(sprintf('X-Peak-Memory-MB: %.2f', $peakRealMb));
    header(sprintf('X-Peak-Memory-Used-MB: %.3f', $peakUsedMb));
    if (CacheStatus::$status !== null) {
        header('X-Cache: ' . CacheStatus::$status);
    }

    error_log(sprintf(
        '[profile] %s %s | час: %.2f мс | пам\'ять: %.2f МБ (виділено) / %.3f МБ (використано) | SQL-запитів: %d%s',
        $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        $_SERVER['REQUEST_URI'] ?? '',
        $elapsedMs,
        $peakRealMb,
        $peakUsedMb,
        QueryCounter::$count,
        CacheStatus::$status !== null ? ' | кеш: ' . CacheStatus::$status : ''
    ));
}
