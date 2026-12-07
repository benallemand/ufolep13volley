<?php
try {
    require_once __DIR__ . '/../classes/Emails.php';
    $email = new Emails();
    // Rappels des signatures manquantes à J+3 et J+6 (issue #538) : une erreur
    // ici ne doit pas bloquer le résumé d'activité.
    try {
        $email->insert_mail_missing_signatures_reminders();
    } catch (Exception $exception) {
        error_log('Rappels des signatures : ' . $exception->getMessage());
    }
    $email->insert_email_activity();
} catch (Exception $exception) {
    echo json_encode(array(
        'success' => false,
        'message' => $exception->getMessage()
    ));
}
