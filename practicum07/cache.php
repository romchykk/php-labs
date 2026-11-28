<?php
/**
 * cache.php — простий файловий кеш із TTL (ПР №7, крок 6)
 *
 * Файли лежать у системній тимчасовій папці (XAMPP: зазвичай C:\xampp\tmp).
 * Інвалідація: явна через cacheForget() після зміни даних + природна за TTL.
 */

declare(strict_types=1);

final class CacheStatus
{
    /** 'HIT' | 'MISS' | null (кеш у цьому запиті не використовувався) */
    public static ?string $status = null;
}

function cacheFile(string $key): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'students_cache_' . md5($key) . '.json';
}

/**
 * Повертає значення з кешу, якщо воно свіже; інакше викликає $producer,
 * зберігає результат і повертає його.
 */
function cacheRemember(string $key, int $ttlSeconds, callable $producer): mixed
{
    $file = cacheFile($key);

    if (is_file($file) && (time() - filemtime($file)) < $ttlSeconds) {
        $raw = @file_get_contents($file);
        if ($raw !== false) {
            $data = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                CacheStatus::$status = 'HIT';
                return $data;
            }
        }
    }

    CacheStatus::$status = 'MISS';
    $data = $producer();

    // Пишемо в тимчасовий файл і перейменовуємо: паралельні запити від ab
    // ніколи не прочитають напівзаписаний JSON
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE)) !== false) {
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
        }
    }

    return $data;
}

function cacheForget(string $key): void
{
    @unlink(cacheFile($key));
}
