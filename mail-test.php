<?php

/**
 * Email diagnostic page
 *
 * Upload this file together with the rest of the site, then visit
 * /mail-test (or /mail-test.php) on your live server. It sends one test
 * email to the address configured in 'mailer/from_email'
 * (lib/assets/Config.php) and reports exactly what happened.
 *
 * The page can only send mail to the address YOU configured — it accepts no
 * user input, so it can never be abused to send email to other people.
 *
 * Delete this file once email has been confirmed working.
 */

require_once('./vendor' . DIRECTORY_SEPARATOR . 'autoload.php');

use app\assets\Config;
use app\assets\Mailer;

$transport  = Mailer::activeTransport();
$fromEmail  = (string) Config::get('mailer/from_email');
$fromName   = (string) Config::get('mailer/from_name');
$apiKeySet  = (string) Config::get('mailer/api_key') !== "";

$result    = null;
$errorMsg  = "";

if (isset($_GET['send'])) {
    $result = Mailer::send(
        $fromEmail,
        "HousingQuest Mail Test",
        "
            <html>
            <body style='font-family: Arial, sans-serif; max-width: 560px;'>
                <h2 style='color: #0ea5e9;'>It works! 🎉</h2>
                <p>
                    This is a test email from your HousingQuest website on
                    <b>" . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'your server') . "</b>.
                </p>
                <p>
                    If you can read this, outgoing email from your site is now working.
                    Sent through the <b>" . htmlspecialchars($transport) . "</b> transport.
                </p>
                <p style='color: #64748b; font-size: 13px;'>" . date('r') . "</p>
            </body>
            </html>
        ",
        ['toName' => $fromName]
    );

    $errorMsg = $result ? "" : Mailer::getLastError();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>HousingQuest &mdash; Email Test</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; background: #f1f5f9; margin: 0; padding: 40px 16px; }
        .card { background: #fff; max-width: 640px; margin: 0 auto; border-radius: 16px; padding: 28px 32px; box-shadow: 0 10px 25px rgba(15, 23, 42, .08); }
        h1 { margin: 0 0 4px; font-size: 24px; color: #0f172a; }
        .sub { color: #64748b; margin: 0 0 24px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
        td { padding: 10px 0; border-bottom: 1px solid #e2e8f0; font-size: 14px; }
        td:first-child { color: #64748b; width: 180px; }
        .ok { color: #22c55e; font-weight: bold; }
        .bad { color: #ef4444; font-weight: bold; }
        .warn { color: #f59e0b; font-weight: bold; }
        .btn { display: inline-block; background: #0ea5e9; color: #fff; border: 0; border-radius: 10px; padding: 12px 24px; font-size: 15px; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #0284c7; }
        .notice { background: #fefce8; border: 1px solid #fde047; border-radius: 10px; padding: 12px 16px; font-size: 13px; color: #854d0e; margin-top: 24px; }
        pre { background: #0f172a; color: #f8fafc; padding: 12px 16px; border-radius: 10px; font-size: 13px; white-space: pre-wrap; word-break: break-word; }
    </style>
</head>
<body>
    <div class="card">
        <h1>✉️ HousingQuest Email Test</h1>
        <p class="sub">Checks whether outgoing email works on this server.</p>

        <table>
            <tr>
                <td>Transport</td>
                <td>
                    <?php if ($transport === 'brevo'): ?>
                        <span class="ok">Brevo API</span> &mdash; email is routed over HTTPS, which works on free shared hosting.
                    <?php else: ?>
                        <span class="warn">PHP mail() (fallback)</span> &mdash; a Brevo API key is not configured yet,
                        so PHP's mail() is being used. mail() is usually disabled on free shared hosting!
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <td>Brevo API key</td>
                <td class="<?= $apiKeySet ? 'ok' : 'bad' ?>"><?= $apiKeySet ? 'Configured ✓' : 'Not set ✗ (paste it in lib/assets/Config.php)' ?></td>
            </tr>
            <tr>
                <td>Sender</td>
                <td><?= htmlspecialchars("{$fromName} <{$fromEmail}>") ?></td>
            </tr>
            <tr>
                <td>Test goes to</td>
                <td><?= htmlspecialchars($fromEmail) ?></td>
            </tr>
        </table>

        <a class="btn" href="?send=1">Send test email</a>

        <?php if ($result !== null): ?>
            <?php if ($result): ?>
                <div class="notice" style="background:#f0fdf4;border-color:#86efac;color:#14532d;">
                    ✅ <b>Test email sent.</b> Check the inbox of <?= htmlspecialchars($fromEmail) ?>
                    (and the spam folder). Email from your website is now working — you can delete this file.
                </div>
            <?php else: ?>
                <div class="notice" style="background:#fef2f2;border-color:#fca5a5;color:#7f1d1d;">
                    ❌ <b>The test email could not be sent:</b>
                    <pre><?= htmlspecialchars($errorMsg) ?></pre>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="notice">
            ⚠️ After confirming email works, <b>delete mail-test.php</b> from your server.
        </div>
    </div>
</body>
</html>
