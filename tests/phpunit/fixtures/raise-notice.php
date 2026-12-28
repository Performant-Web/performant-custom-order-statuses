<?php
/**
 * Raises one notice from a file under the plugin directory, so the error capture can be shown to catch it.
 *
 * @package Performant\OrderStatuses
 */

// Deliberate: UnknownStatusTest needs this notice to come from a file under PERFSTATUS_DIR.
trigger_error( 'fixture notice', E_USER_NOTICE ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- Deliberate: the test needs this notice.
