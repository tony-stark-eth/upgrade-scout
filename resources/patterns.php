<?php

declare(strict_types=1);

use UpgradeScout\Pattern\LanguageConstruct;
use UpgradeScout\Pattern\Pattern;

/*
 * Catalogue of hand-rolled patterns and the component that replaces them.
 * Order does not matter: the report sorts by occurrences.
 */
return [
    new Pattern(
        id: 'request-superglobals',
        title: 'Direct access to request data ($_GET, $_POST, $_COOKIE, $_FILES, $_SERVER)',
        component: 'symfony/http-foundation',
        replacement: 'Request object',
        superglobals: ['_GET', '_POST', '_REQUEST', '_COOKIE', '_FILES', '_SERVER'],
    ),
    new Pattern(
        id: 'raw-response',
        title: 'Raw response handling (header(), setcookie(), http_response_code())',
        component: 'symfony/http-foundation',
        replacement: 'Response objects',
        functions: ['header', 'header_remove', 'headers_sent', 'setcookie', 'setrawcookie', 'http_response_code'],
    ),
    new Pattern(
        id: 'native-session',
        title: 'Native session handling',
        component: 'symfony/http-foundation',
        replacement: 'Session service',
        functions: ['session_*'],
        superglobals: ['_SESSION'],
    ),
    new Pattern(
        id: 'raw-database',
        title: 'Raw database access',
        component: 'doctrine/dbal',
        replacement: 'connection with prepared statements',
        functions: ['mysql_*', 'mysqli_*', 'pg_*', 'sqlite_*', 'mssql_*', 'sqlsrv_*', 'oci_*', 'odbc_*'],
        classes: ['mysqli', 'PDO', 'SQLite3'],
    ),
    new Pattern(
        id: 'mail',
        title: 'mail() and unmaintained mail libraries',
        component: 'symfony/mailer',
        replacement: 'Mailer with transports',
        functions: ['mail', 'mb_send_mail'],
        classes: ['Swift_*', 'PHPMailer', 'PHPMailer\PHPMailer\*', 'Zend_Mail*'],
    ),
    new Pattern(
        id: 'http-calls',
        title: 'cURL and socket based HTTP calls',
        component: 'symfony/http-client',
        replacement: 'HttpClient',
        functions: ['curl_*', 'fsockopen', 'pfsockopen'],
    ),
    new Pattern(
        id: 'shell',
        title: 'Shell execution',
        component: 'symfony/process',
        replacement: 'Process with argument arrays',
        functions: ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'],
        constructs: [LanguageConstruct::Backticks],
    ),
    new Pattern(
        id: 'filesystem',
        title: 'Low-level filesystem calls',
        component: 'symfony/filesystem, symfony/finder',
        replacement: 'Filesystem and Finder',
        functions: [
            'fopen', 'fwrite', 'fputs', 'file_put_contents', 'unlink', 'mkdir', 'rmdir', 'rename', 'copy',
            'glob', 'scandir', 'opendir', 'readdir', 'chmod', 'chown', 'touch', 'tempnam',
        ],
    ),
    new Pattern(
        id: 'global-state',
        title: 'Global state (global keyword, $GLOBALS)',
        component: 'symfony/dependency-injection',
        replacement: 'constructor injection',
        superglobals: ['GLOBALS'],
        constructs: [LanguageConstruct::GlobalStatement],
    ),
    new Pattern(
        id: 'manual-includes',
        title: 'Manual include/require wiring',
        component: 'Composer autoloading, symfony/dependency-injection',
        replacement: 'PSR-4 classes and services',
        constructs: [LanguageConstruct::IncludeExpression],
    ),
    new Pattern(
        id: 'html-in-php',
        title: 'HTML mixed into PHP (inline HTML, echo, print)',
        component: 'twig/twig',
        replacement: 'templates with auto-escaping',
        constructs: [LanguageConstruct::InlineHtml, LanguageConstruct::EchoOutput],
    ),
    new Pattern(
        id: 'env-config',
        title: 'Configuration through environment calls and constants',
        component: 'symfony/dotenv, symfony/config',
        replacement: 'typed parameters',
        functions: ['getenv', 'putenv', 'define', 'ini_set', 'parse_ini_file'],
        superglobals: ['_ENV'],
    ),
    new Pattern(
        id: 'exit',
        title: 'exit() and die() as control flow',
        component: 'symfony/http-kernel',
        replacement: 'exceptions and kernel responses',
        constructs: [LanguageConstruct::ExitCall],
    ),
    new Pattern(
        id: 'weak-crypto',
        title: 'Weak hashing and randomness',
        component: 'symfony/password-hasher, symfony/uid',
        replacement: 'password hashers, random_bytes(), Uuid',
        functions: ['md5', 'sha1', 'crypt', 'rand', 'mt_rand', 'srand', 'mt_srand', 'uniqid'],
    ),
    new Pattern(
        id: 'native-serialization',
        title: 'Native serialization',
        component: 'symfony/serializer',
        replacement: 'Serializer with explicit formats',
        functions: ['serialize', 'unserialize'],
    ),
    new Pattern(
        id: 'clock',
        title: 'Direct clock access',
        component: 'symfony/clock',
        replacement: 'ClockInterface',
        functions: ['time', 'date', 'gmdate', 'strtotime', 'mktime', 'microtime', 'date_default_timezone_set'],
    ),
    new Pattern(
        id: 'adhoc-logging',
        title: 'Ad-hoc logging and debug output',
        component: 'monolog/monolog',
        replacement: 'PSR-3 logger',
        functions: ['error_log', 'syslog', 'var_dump', 'print_r', 'debug_print_backtrace', 'trigger_error'],
    ),
    new Pattern(
        id: 'manual-validation',
        title: 'Hand-written input validation',
        component: 'symfony/validator',
        replacement: 'constraints on input objects',
        functions: ['filter_var', 'filter_input', 'filter_input_array', 'checkdate', 'ctype_*'],
    ),
    new Pattern(
        id: 'extension-cache',
        title: 'Caches bound to one extension',
        component: 'symfony/cache',
        replacement: 'PSR-6 and PSR-16 adapters',
        functions: ['apc_*', 'apcu_*', 'memcache_*', 'wincache_*', 'xcache_*'],
        classes: ['Memcache', 'Memcached', 'Redis'],
    ),
    new Pattern(
        id: 'gettext',
        title: 'gettext translations',
        component: 'symfony/translation',
        replacement: 'Translator with catalogues',
        functions: ['gettext', '_', 'ngettext', 'dgettext', 'bindtextdomain', 'textdomain'],
    ),
    new Pattern(
        id: 'dynamic-code',
        title: 'Dynamic code (eval, create_function)',
        component: 'plain PHP',
        replacement: 'closures and explicit classes',
        functions: ['create_function', 'assert_options'],
        constructs: [LanguageConstruct::EvalCall],
    ),
];
