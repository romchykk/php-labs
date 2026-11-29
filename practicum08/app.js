// app.js — підтвердження видалення (ПР №8, крок 5)
// Ім'я береться з data-атрибута як текст, а не вставляється в код onclick="...",
// тому лапки чи <script> в імені не можуть стати JavaScript-кодом.
// confirm() — лише зручність для користувача, а не захист: справжній захист — POST + CSRF-токен на сервері.

document.querySelectorAll('form.js-confirm-delete').forEach(function (form) {
    form.addEventListener('submit', function (event) {
        var name = form.dataset.name || '';
        if (!window.confirm('Видалити студента «' + name + '»?')) {
            event.preventDefault();
        }
    });
});
