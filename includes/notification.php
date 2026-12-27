
<?php

function showNotification($type = 'success', $message = '')
{
    if ($message === '') {
        return;
    }

    $isSuccess = ($type === 'success');

    $title = $isSuccess ? 'Success' : 'Notification';
    $icon = $isSuccess
        ? 'bi-check-circle-fill'
        : 'bi-exclamation-circle-fill';

    $class = $isSuccess ? 'success' : 'error';

    ?>
    <div class="custom-toast <?php echo $class; ?>" role="alert">

        <div class="toast-icon">
            <i class="bi <?php echo $icon; ?>"></i>
        </div>

        <div class="toast-content">
            <div class="toast-title">
                <?php echo $title; ?>
            </div>

            <div class="toast-message">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        </div>

        <button type="button" class="toast-close"
                onclick="this.closest('.custom-toast').remove();">
            &times;
        </button>

    </div>
    <?php
}

function displayNotifications()
{
    if (isset($_SESSION['success_notification'])) {
        showNotification('success', $_SESSION['success_notification']);
        unset($_SESSION['success_notification']);
    }

    if (isset($_SESSION['failure_notification'])) {
        showNotification('error', $_SESSION['failure_notification']);
        unset($_SESSION['failure_notification']);
    }

    // if (isset($_SESSION['nameError'])) {
    //     showNotification('error', $_SESSION['nameError']);
    //     unset($_SESSION['nameError']);
    // }
}
