<?php

namespace app\assets;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

class Config
{

    /**
     * Application's essential credentials
     *
     * @param array $config
     *
     */
    protected static $config = [
        'mysql' => [
            'server'    =>  'localhost',
            'host'      =>  'root',
            'password'  =>  '',
            'dbName'    =>  'housing-quest'
        ],

        /**
         * Outgoing email settings.
         *
         * Free shared hosting disables PHP's mail() function, so emails are
         * sent through the Brevo (formerly Sendinblue) HTTPS API instead —
         * an ordinary outbound HTTPS call that every host allows. The mailer
         * itself lives in lib/assets/Mailer.php.
         */
        'mailer' => [
            /**
             * 'brevo'  Sends mail through the Brevo API (recommended — works
             *          on free shared hosting). Requires 'api_key' below.
             *
             * 'mail'   Uses PHP's native mail() function. Only useful on
             *          servers that actually allow mail() (e.g. XAMPP/Laragon).
             *
             * Note: the mailer automatically falls back to 'mail' when no
             * Brevo API key has been entered yet.
             */
            'provider'   =>  'brevo',

            /**
             * Brevo API key (starts with "xkeysib-").
             * Create a free account at https://www.brevo.com (300 emails/day,
             * no credit card required) and copy the key from
             * https://app.brevo.com/settings/keys/api
             */
            'api_key'    =>  '',

            /**
             * The address emails are sent FROM. This must be verified in your
             * Brevo account (Senders, Domains & Dedicated IPs -> Senders) or
             * Brevo will refuse to deliver the mail.
             */
            'from_email' =>  'ojimahwisdom@gmail.com',
            'from_name'  =>  'HousingQuest',
        ],

        'site' => [
            /**
             * Where messages submitted through the contact form are delivered
             */
            'admin_email' =>  'ojimahwisdom01@gmail.com',
        ],
    ];



    /**
     * Returns the value of a config parameter
     *
     * @param string $param
     *
     * @return string $config
     */
    public static function get(string $param)
    {
        $paths      =   explode('/', $param);
        $config     =   static::$config;

        foreach ($paths as $path) {
            if (isset($config[$path])) {
                $config = $config[$path];
            } else {
                return false;
            }
        }

        return $config;
    }
}
