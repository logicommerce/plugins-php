<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use SDK\Core\Resources\Logger\LoggerAdapter;

/**
 * The plugin's own log, on LogiCommerce's logger (the SDK's LoggerAdapter, like ExceptionLogger): every line carries
 * the commerce, the request and the IP, goes wherever the store sends its logs (LOG_HANDLER: syslog, or a file under
 * LOG_PATH/magicfront/) and is switched off with LOG_ENABLED or MAGICFRONTLOGGER_ENABLED. Never error_log()
 * (AGENTS.md §4).
 *
 * `code` says what happened, one constant per event. The adapter keeps only the keys it declares and drops the rest
 * of the context without a word, so a new field goes into PARAMS first.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class MagicfrontLogger extends LoggerAdapter {

    /** The editor canvas language could not be applied to a render: prices and dates keep the session's. */
    public const CONTENT_LOCALE_NOT_APPLIED = 'content_locale_not_applied';

    /** The header's category tree could not be read: the menu shows its empty state. */
    public const HEADER_CATEGORY_MENU_UNAVAILABLE = 'header_category_menu_unavailable';

    /** A widget stream could not paint its widgets: the page fetches each module on its own. */
    public const WIDGET_STREAM_FAILED = 'widget_stream_failed';

    /**
     * A row of the references table: the plugin's port of LogiCommerce's rule says something else than the API for
     * the chosen combination (once per product and request). The row keeps the computed status; the line says
     * LogiCommerce may have changed its rule.
     */
    public const COMBINATION_STATUS_DIFFERS = 'combination_status_differs';

    protected const REQUIRED_PARAMS = ['code'];

    protected const PARAMS = ['widgetType', 'widgetId', 'reason', 'line', 'language', 'errorClass', 'errorMessage'];

    /**
     * Logs one event and never throws: a log that cannot be written must not break the render it reports on.
     *
     * @param string $level a PSR-3 level (warning, error…)
     * @param string $code one of this class's event constants
     * @param array $context only the keys in PARAMS reach the line
     */
    public static function record(string $level, string $code, string $message, array $context = []): void {
        try {
            self::getInstance()->log($level, $message, ['code' => $code] + $context);
        } catch (\Throwable) {
            // Building the logger failed (its own failures inside log() go to the SDK's fallback): nowhere to write.
        }
    }

    protected function getLoggerName(): string {
        return 'magicfront_log';
    }

    protected function getLogName(): string {
        return 'magicfront';
    }
}
