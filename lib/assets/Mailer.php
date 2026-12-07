<?php

namespace app\assets;

/**
 * Dependency-free mailer for HousingQuest.
 *
 * Free shared hosts (InfinityFree, 000webhost, ProFreeHost, e.t.c.) disable
 * PHP's mail() function, so emails sent with it never leave the server. This
 * class sends mail through the Brevo (formerly Sendinblue) HTTPS API instead
 * — just an ordinary outbound HTTPS request on port 443, which every shared
 * host allows — and falls back to PHP's native mail() when no Brevo API key
 * is configured (e.g. on a local XAMPP/Laragon setup).
 *
 * It needs no Composer packages: it is loaded through the existing app\
 * PSR-4 autoloader mapping (app\assets\Mailer => lib/assets/Mailer.php).
 *
 * Setup (a detailed walkthrough lives in the README):
 *  1. Create a free account at https://www.brevo.com (300 emails/day, no card).
 *  2. Verify your sender address under Senders, Domains & Dedicated IPs.
 *  3. Copy your API key (starts with "xkeysib-") from
 *     https://app.brevo.com/settings/keys/api
 *  4. Fill in the 'mailer' section of lib/assets/Config.php.
 */
class Mailer
{
    /**
     * Holds the reason the last send attempt failed
     *
     * @var string
     */
    private static $lastError = "";

    /**
     * Sends an HTML email through the configured transport.
     *
     * @param string $to        Recipient email address
     * @param string $subject   Email subject
     * @param string $html      Email body (HTML)
     * @param array  $options   Optional overrides:
     *                          - 'toName'      => recipient display name
     *                          - 'fromEmail'   => sender address (must be verified with Brevo)
     *                          - 'fromName'    => sender display name
     *                          - 'replyTo'     => reply-to address (e.g. the visitor who filled a form)
     *                          - 'replyToName' => reply-to display name
     *
     * @return bool True when the message was accepted for delivery
     */
    public static function send(string $to, string $subject, string $html, array $options = []): bool
    {
        self::$lastError = "";

        $to      = trim($to);
        $subject = trim($subject);

        if ($to === "" || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            self::$lastError = "The recipient address '{$to}' is not a valid email.";

            return false;
        }

        if ($subject === "") {
            $subject = "(No subject)";
        }

        // Route through Brevo when a key has been configured, otherwise fall
        // back to PHP's native mail() for local XAMPP/Laragon setups.
        if (self::activeTransport() === "brevo") {
            return self::sendViaBrevo($to, $subject, $html, $options);
        }

        return self::sendViaNativeMail($to, $subject, $html, $options);
    }

    /**
     * The transport the next send() call will use
     *
     * @return string 'brevo' when a Brevo API key is configured, 'mail' otherwise
     */
    public static function activeTransport(): string
    {
        $provider = strtolower((string) Config::get('mailer/provider'));
        $apiKey   = (string) Config::get('mailer/api_key');

        return ($provider === "brevo" && $apiKey !== "") ? "brevo" : "mail";
    }

    /**
     * The reason the last send attempt failed (empty string when it succeeded)
     *
     * @return string
     */
    public static function getLastError(): string
    {
        return self::$lastError;
    }

    /**
     * Sends the message through the Brevo HTTPS API
     *
     * @param string $to
     * @param string $subject
     * @param string $html
     * @param array  $options
     *
     * @return bool
     */
    private static function sendViaBrevo(string $to, string $subject, string $html, array $options): bool
    {
        $payload = json_encode(
            self::buildBrevoPayload($to, $subject, $html, $options),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        [$status, $body] = self::postJson(
            "https://api.brevo.com/v3/smtp/email",
            [
                "accept: application/json",
                "content-type: application/json",
                "api-key: " . (string) Config::get('mailer/api_key'),
            ],
            (string) $payload
        );

        if ($status >= 200 && $status < 300) {
            return true;
        }

        self::$lastError = self::brevoErrorMessage($status, $body);

        return false;
    }

    /**
     * Builds the JSON payload Brevo's POST /v3/smtp/email endpoint expects
     *
     * @param string $to
     * @param string $subject
     * @param string $html
     * @param array  $options
     *
     * @return array
     */
    protected static function buildBrevoPayload(string $to, string $subject, string $html, array $options): array
    {
        $payload = [
            "sender" => [
                "name"  => self::safeHeaderValue($options['fromName'] ?? (string) Config::get('mailer/from_name')),
                "email" => self::safeHeaderValue($options['fromEmail'] ?? (string) Config::get('mailer/from_email')),
            ],
            "to" => [
                [
                    "email" => $to,
                    "name"  => self::safeHeaderValue($options['toName'] ?? $to),
                ],
            ],
            "subject"    => $subject,
            "htmlContent" => $html,
        ];

        $replyTo = trim((string) ($options['replyTo'] ?? ""));

        if ($replyTo !== "" && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $payload["replyTo"] = [
                "email" => $replyTo,
                "name"  => self::safeHeaderValue($options['replyToName'] ?? $replyTo),
            ];
        }

        return $payload;
    }

    /**
     * Turns a failed Brevo response into a human-readable message
     *
     * @param int    $status
     * @param string $body
     *
     * @return string
     */
    private static function brevoErrorMessage(int $status, string $body): string
    {
        $detail = "";

        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $detail = (string) ($decoded['message'] ?? $decoded['error'] ?? "");
        } elseif ($body !== "") {
            // Non-JSON body — usually a transport-level error message
            $detail = $body;
        }

        switch ($status) {
            case 0:
                return "Brevo request failed: {$detail}";
            case 401:
                return "Brevo rejected the API key (401). Check the 'api_key' in lib/assets/Config.php. {$detail}";
            case 429:
                return "Brevo daily email quota exceeded (429). {$detail}";
            default:
                return "Brevo returned HTTP {$status}. " .
                    ($detail !== "" ? $detail : "(Hint: make sure the 'from_email' in lib/assets/Config.php is verified under Senders in your Brevo account.)");
        }
    }

    /**
     * POSTs a JSON body and returns [httpStatusCode, responseBody]
     *
     * @param string $url
     * @param array  $headers
     * @param string $payload
     *
     * @return array
     */
    private static function postJson(string $url, array $headers, string $payload): array
    {
        // cURL is available on practically every shared host and is preferred
        if (function_exists("curl_init")) {
            $curl = curl_init($url);

            curl_setopt_array($curl, [
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_SSL_VERIFYPEER => true,
            ]);

            $response = curl_exec($curl);
            $status   = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $error    = curl_error($curl);
            curl_close($curl);

            if ($response === false) {
                return [0, "cURL request failed: {$error}"];
            }

            return [$status, (string) $response];
        }

        // Extremely rare fallback for hosts compiled without cURL
        $context = stream_context_create([
            "http" => [
                "method"        => "POST",
                "header"        => implode("\r\n", $headers),
                "content"       => $payload,
                "timeout"       => 30,
                "ignore_errors" => true,
            ],
            "ssl" => [
                "verify_peer"      => true,
                "verify_peer_name" => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            return [0, "The HTTPS request to Brevo failed."];
        }

        return [self::statusCodeFromHeaders($http_response_header ?? []), (string) $response];
    }

    /**
     * Extracts the status code from the $http_response_header array
     *
     * @param array $headers
     *
     * @return int
     */
    private static function statusCodeFromHeaders(array $headers): int
    {
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return 0;
    }

    /**
     * Sends the message through PHP's native mail() function.
     * Only works on servers that actually allow mail() (local setups, most
     * paid hosts). Used as the fallback when no Brevo key is configured.
     *
     * @param string $to
     * @param string $subject
     * @param string $html
     * @param array  $options
     *
     * @return bool
     */
    private static function sendViaNativeMail(string $to, string $subject, string $html, array $options): bool
    {
        $fromEmail = $options['fromEmail'] ?? (string) Config::get('mailer/from_email');
        $fromName  = self::safeHeaderValue($options['fromName'] ?? (string) Config::get('mailer/from_name'));
        $fromEmail = self::safeHeaderValue($fromEmail);

        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";

        $replyTo = trim((string) ($options['replyTo'] ?? ""));

        if ($replyTo !== "" && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $replyToName = self::safeHeaderValue((string) ($options['replyToName'] ?? ""));
            $replyTo     = self::safeHeaderValue($replyTo);

            $headers .= "Reply-To: {$replyToName} <{$replyTo}>\r\n";
        }

        if (@mail($to, $subject, $html, $headers)) {
            return true;
        }

        self::$lastError =
            "PHP mail() is not available on this server. Free shared hosts usually disable it — " .
            "configure a Brevo API key in the 'mailer' section of lib/assets/Config.php to fix this.";

        return false;
    }

    /**
     * Strips CR/LF from a value so it can be used in a mail header safely
     *
     * @param string $value
     *
     * @return string
     */
    private static function safeHeaderValue(string $value): string
    {
        return str_replace(["\r", "\n"], "", $value);
    }
}
