<?php
class JES_Logger {
    const LOG_FILE = 'job-embedding-search.log';
    private static $log_path;

    public static function init() {
        $upload_dir = wp_upload_dir();
        self::$log_path = trailingslashit($upload_dir['basedir']) . self::LOG_FILE;
        
        if (!file_exists(self::$log_path)) {
            file_put_contents(self::$log_path, '');
            chmod(self::$log_path, 0666);
        }
    }

    public static function log($message, $level = 'info') {
        $timestamp = current_time('mysql');
        $log_entry = "[$timestamp] [$level] $message" . PHP_EOL;
        
        error_log($log_entry, 3, self::$log_path);
    }

    public static function error($message) {
        self::log($message, 'error');
    }

    public static function debug($message) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            self::log($message, 'debug');
        }
    }

    public static function get_logs($limit = 100) {
        if (!file_exists(self::$log_path)) {
            return [];
        }
        
        $logs = file(self::$log_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return array_slice(array_reverse($logs), 0, $limit);
    }
}