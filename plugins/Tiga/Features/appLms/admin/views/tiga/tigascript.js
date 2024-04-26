$(function() {
        'use strict'

    const openBtn = document.getElementById('openBtn');
    const notificationBox = document.getElementById('notificationBox');
    const closeBtn = document.querySelector('.closeBtn');

    function openNotification() {
    notificationBox.style.right = '20px';
    }

    function closeNotification() {
    notificationBox.style.right = '-300px';
    }

    function toggleNotification() {
        var isOpen = notificationBox.style.right === '20px';
        if (isOpen) {
            closeNotification();
        } else {
            openNotification();
        }
    }

    openBtn.addEventListener('click', toggleNotification);
    closeBtn.addEventListener('click', closeNotification);
});
