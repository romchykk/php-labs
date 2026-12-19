// script.js — AJAX-логіка для варіанту №11 «Облік студентів»

'use strict';

/* ── Елементи DOM ──────────────────────────────────────────────── */
const searchInput      = document.getElementById('search');
const resultsContainer = document.getElementById('results-container');
const countBadge       = document.getElementById('count-badge');
const addForm          = document.getElementById('add-form');
const submitBtn        = document.getElementById('submit-btn');
const messageEl        = document.getElementById('message');

/* ── Стан ──────────────────────────────────────────────────────── */
let sortState = { key: 'id', dir: 'asc' };
let currentStudents = [];   // студенти, що зараз показані в таблиці

/* ── Допоміжні функції ─────────────────────────────────────────── */

function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function gradeClass(grade) {
    const g = parseFloat(grade);
    if (g >= 80) return 'grade-high';
    if (g >= 60) return 'grade-mid';
    return 'grade-low';
}

function showMessage(text, type = 'success') {
    messageEl.textContent = text;
    messageEl.className = type;
}

function showError(text) {
    resultsContainer.innerHTML =
        `<div class="state-msg" style="color:#c0392b">⚠ ${escHtml(text)}</div>`;
    countBadge.textContent = '—';
}

function pluralStudents(n) {
    if (n % 10 === 1 && n % 100 !== 11) return 'студент';
    if ([2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100)) return 'студенти';
    return 'студентів';
}

function updateCount() {
    const n = currentStudents.length;
    countBadge.textContent = `${n} ${pluralStudents(n)}`;
}

/** Текст помилки з JSON-відповіді сервера (422 → масив errors, інші → error). */
function errorText(data, status) {
    if (data && Array.isArray(data.errors)) return data.errors.join('; ');
    if (data && data.error) return data.error;
    return `Помилка сервера: ${status}`;
}

/** Безпечний розбір JSON: якщо сервер повернув не JSON — не падаємо. */
async function readJson(response) {
    try { return await response.json(); } catch { return null; }
}

/** Чи підпадає група під активний фільтр (як LIKE '%q%' без урахування регістру). */
function matchesFilter(student) {
    const q = searchInput.value.trim().toLowerCase();
    return q === '' || String(student.group_name).toLowerCase().includes(q);
}

/* ── Сортування ────────────────────────────────────────────────── */

function sortStudents(students) {
    const { key, dir } = sortState;
    return [...students].sort((a, b) => {
        let va = a[key], vb = b[key];
        if (key === 'average_grade' || key === 'id') {
            return dir === 'asc' ? parseFloat(va) - parseFloat(vb) : parseFloat(vb) - parseFloat(va);
        }
        va = String(va).toLowerCase();
        vb = String(vb).toLowerCase();
        if (va < vb) return dir === 'asc' ? -1 : 1;
        if (va > vb) return dir === 'asc' ?  1 : -1;
        return 0;
    });
}

function sortIcon(col) {
    if (sortState.key !== col) return '<span class="sort-icon">↕</span>';
    return sortState.dir === 'asc'
        ? '<span class="sort-icon active">↑</span>'
        : '<span class="sort-icon active">↓</span>';
}

/* ── Рендер рядка ──────────────────────────────────────────────── */

function buildRow(student, isNew = false) {
    const cls   = gradeClass(student.average_grade);
    const width = Math.min(100, Math.max(0, parseFloat(student.average_grade)));
    const grade = parseFloat(student.average_grade).toFixed(2);

    return `
    <tr data-id="${escHtml(student.id)}"${isNew ? ' class="new-row"' : ''}>
      <td>${escHtml(student.id)}</td>
      <td class="c-name">${escHtml(student.name)}</td>
      <td class="c-group">${escHtml(student.group_name)}</td>
      <td class="c-grade">
        <div class="grade-cell">
          <div class="grade-bar-bg">
            <div class="grade-bar ${cls}" style="width:${width}%"></div>
          </div>
          <span class="grade-val ${cls}">${escHtml(grade)}</span>
        </div>
      </td>
      <td class="c-actions">
        <button type="button" class="edit-btn" title="Редагувати запис">✏️</button>
      </td>
    </tr>`;
}

/* ── Рендер таблиці ────────────────────────────────────────────── */

function renderTable(students) {
    currentStudents = students;

    if (students.length === 0) {
        resultsContainer.innerHTML = '<div class="state-msg">Нічого не знайдено</div>';
        updateCount();
        return;
    }

    const rows = sortStudents(students).map(s => buildRow(s)).join('');

    resultsContainer.innerHTML = `
    <div class="table-wrap">
      <table id="results">
        <thead>
          <tr>
            <th class="sortable" data-col="id"># ${sortIcon('id')}</th>
            <th class="sortable" data-col="name">ПІБ студента ${sortIcon('name')}</th>
            <th class="sortable" data-col="group_name">Група ${sortIcon('group_name')}</th>
            <th class="sortable" data-col="average_grade">Середній бал ${sortIcon('average_grade')}</th>
            <th>Дії</th>
          </tr>
        </thead>
        <tbody id="tbody">
          ${rows}
        </tbody>
      </table>
    </div>`;

    resultsContainer.querySelectorAll('th.sortable').forEach(th => {
        th.addEventListener('click', () => {
            const col = th.dataset.col;
            sortState.dir = (sortState.key === col && sortState.dir === 'asc') ? 'desc' : 'asc';
            sortState.key = col;
            renderTable(currentStudents);
        });
    });

    updateCount();
}

/* ── Додавання рядка без перемальовування таблиці ──────────────── */

function appendRow(student) {
    // Якщо новий студент не підпадає під активний фільтр — у таблиці його не показуємо
    if (!matchesFilter(student)) return false;

    const tbody = document.getElementById('tbody');
    if (!tbody) {
        // Таблиці ще немає (порожній стан) — будуємо її з одного рядка
        renderTable([student]);
        document.querySelector(`#tbody tr[data-id="${CSS.escape(String(student.id))}"]`)
            ?.classList.add('new-row');
        return true;
    }

    tbody.insertAdjacentHTML('beforeend', buildRow(student, true));
    currentStudents.push(student);
    updateCount();
    return true;
}

/* ── Редагування запису в рядку (вимога варіанту 11) ───────────── */

// Делегування подій: обробник один на весь контейнер, працює і для нових рядків
resultsContainer.addEventListener('click', (e) => {
    const btn = e.target.closest('.edit-btn');
    if (btn) startEdit(btn.closest('tr'));
});

function startEdit(tr) {
    if (tr.classList.contains('editing')) return;

    const id      = tr.dataset.id;
    const student = currentStudents.find(s => String(s.id) === String(id));
    if (!student) return;

    tr.classList.add('editing');
    const original = tr.innerHTML;

    tr.querySelector('.c-name').innerHTML =
        `<input class="edit-input" name="name" type="text" maxlength="120" value="${escHtml(student.name)}">`;
    tr.querySelector('.c-group').innerHTML =
        `<input class="edit-input edit-short" name="group_name" type="text" maxlength="60" value="${escHtml(student.group_name)}">`;
    tr.querySelector('.c-grade').innerHTML =
        `<input class="edit-input grade-input" name="average_grade" type="number" min="0" max="100" step="0.01"
                value="${escHtml(parseFloat(student.average_grade).toFixed(2))}">`;
    tr.querySelector('.c-actions').innerHTML = `
        <button type="button" class="save-grade-btn" title="Зберегти">✓</button>
        <button type="button" class="cancel-grade-btn" title="Скасувати">✕</button>
        <div class="row-error"></div>`;

    const saveBtn  = tr.querySelector('.save-grade-btn');
    const errorBox = tr.querySelector('.row-error');
    const inputs   = tr.querySelectorAll('.edit-input');
    inputs[0].focus();

    function cancelEdit() {
        tr.innerHTML = original;
        tr.classList.remove('editing');
    }

    async function save() {
        const payload = {
            id,
            name:          tr.querySelector('[name="name"]').value.trim(),
            group_name:    tr.querySelector('[name="group_name"]').value.trim(),
            average_grade: tr.querySelector('[name="average_grade"]').value.trim(),
        };

        saveBtn.disabled = true;
        saveBtn.textContent = '…';
        errorBox.textContent = '';

        try {
            const response = await fetch('api_update.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(payload),
            });
            const data = await readJson(response);

            if (!response.ok || !data) {
                errorBox.textContent = errorText(data, response.status);
                return;
            }

            // Оновлюємо дані в локальному масиві та лише цей рядок у DOM
            const idx = currentStudents.findIndex(s => String(s.id) === String(id));
            if (idx !== -1) currentStudents[idx] = data;

            tr.outerHTML = buildRow(data, true);

        } catch (networkError) {
            errorBox.textContent = 'Мережева помилка: ' + networkError.message;
        } finally {
            if (saveBtn.isConnected) {
                saveBtn.disabled = false;
                saveBtn.textContent = '✓';
            }
        }
    }

    saveBtn.addEventListener('click', save);
    tr.querySelector('.cancel-grade-btn').addEventListener('click', cancelEdit);
    inputs.forEach(inp => inp.addEventListener('keydown', e => {
        if (e.key === 'Enter')  { e.preventDefault(); save(); }
        if (e.key === 'Escape') cancelEdit();
    }));
}

/* ── Завантажити список ────────────────────────────────────────── */

let loadSeq = 0;

async function loadStudents(query = '') {
    const url = 'api_list.php' + (query ? '?q=' + encodeURIComponent(query) : '');
    const seq = ++loadSeq;

    try {
        const response = await fetch(url);
        const data = await readJson(response);
        if (seq !== loadSeq) return;          // відповідь на застарілий запит ігноруємо

        if (!response.ok || !Array.isArray(data)) {
            showError(errorText(data, response.status));
            return;
        }

        renderTable(data);

    } catch (networkError) {
        if (seq !== loadSeq) return;
        showError('Мережева помилка: ' + networkError.message);
    }
}

/* ── Живий пошук ───────────────────────────────────────────────── */

let debounceTimer;

searchInput.addEventListener('input', () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => loadStudents(searchInput.value.trim()), 280);
});

/* ── Додавання студента ────────────────────────────────────────── */

addForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    showMessage('');

    const name          = document.getElementById('f-name').value.trim();
    const group_name    = document.getElementById('f-group').value.trim();
    const average_grade = document.getElementById('f-grade').value.trim();

    submitBtn.disabled = true;
    submitBtn.textContent = 'Зберігаємо…';

    try {
        // Валідацію виконує сервер (422) — помилки показуються під формою
        const response = await fetch('api_add.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ name, group_name, average_grade }),
        });
        const data = await readJson(response);

        if (!response.ok || !data) {
            showMessage(errorText(data, response.status), 'error');
            return;
        }

        const shown = appendRow(data);
        showMessage(
            shown
                ? `Студента "${data.name}" успішно додано!`
                : `Студента "${data.name}" додано, але він не підпадає під поточний фільтр групи.`,
            'success'
        );
        addForm.reset();

    } catch (networkError) {
        showMessage('Мережева помилка: ' + networkError.message, 'error');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Додати';
    }
});

/* ── Старт ──────────────────────────────────────────────────────── */
loadStudents();
