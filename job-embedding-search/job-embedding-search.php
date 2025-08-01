<?php
/*
Plugin Name: Job Embedding Search
Description: AI-powered job search using OpenAI embeddings
Version: 1.7.1
Author: Deepak Chhabra
*/

if (!defined('ABSPATH')) exit;

// Define constants
define('JES_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('JES_PLUGIN_URL', plugin_dir_url(__FILE__));

// Include required files
require_once JES_PLUGIN_PATH . 'includes/class-jes-database.php';
require_once JES_PLUGIN_PATH . 'includes/class-jes-logger.php';
require_once JES_PLUGIN_PATH . 'includes/class-jes-embeddings.php';
require_once JES_PLUGIN_PATH . 'includes/class-jes-search.php';
require_once JES_PLUGIN_PATH . 'includes/class-jes-admin.php';

// Initialize components
register_activation_hook(__FILE__, ['JES_Database', 'activate']);
register_deactivation_hook(__FILE__, ['JES_Database', 'deactivate']);

add_action('plugins_loaded', function() {
    JES_Logger::init();
    JES_Admin::init();
    JES_Embeddings::init();
    JES_Search::init();
});
add_action('admin_init', function() {
    if (is_admin() && isset($_GET['page']) && $_GET['page'] === 'job-embedding-search') {
        @ini_set('memory_limit', '256M');
        @ini_set('max_execution_time', '300');
    }
});
// Add to job-embedding-search.php after the init hook
//add_action('wp_ajax_jes_reindex', 'jes_handle_reindex');
add_action('wp_ajax_jes_get_logs', 'jes_handle_get_logs');

// In your jes_handle_reindex function, add more detailed logging:
/*
function jes_handle_reindex() {
    check_ajax_referer('jes-admin-nonce', 'nonce');
    
    try {
        // Verify nonce first
        if (!check_ajax_referer('jes-admin-nonce', 'nonce', false)) {
            throw new Exception('Security check failed');
        }

        // Check capabilities
        if (!current_user_can('manage_options')) {
            throw new Exception('Permission denied');
        }

        // Test OpenAI connection first
        $test_embedding = JES_Embeddings::generate_embedding('test');
        if (!$test_embedding) {
            throw new Exception('OpenAI API connection failed');
        }		
        JES_Logger::debug('Starting job reindexing process');
        
        $args = [
            'post_type' => 'job_listing',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ];
        
        JES_Logger::debug('Querying jobs with args: ' . print_r($args, true));
        $jobs = get_posts($args);
        JES_Logger::debug('Found ' . count($jobs) . ' jobs to process');
        
        $processed = 0;
        $failed = 0;
        
        foreach ($jobs as $job_id) {
            try {
                JES_Logger::debug("Processing job ID: $job_id");
                $content = JES_Embeddings::prepare_job_content($job_id);
                $embedding = JES_Embeddings::generate_embedding($content);
                
                if ($embedding) {
                    $result = JES_Database::save_embedding($job_id, $embedding);
                    if ($result) {
                        $processed++;
                    } else {
                        $failed++;
                        JES_Logger::error("Failed to save embedding for job $job_id");
                    }
                } else {
                    $failed++;
                    JES_Logger::error("Failed to generate embedding for job $job_id");
                }
            } catch (Exception $e) {
                $failed++;
                JES_Logger::error("Error processing job $job_id: " . $e->getMessage());
            }
        }
        
        JES_Logger::debug("Reindex completed. Processed: $processed, Failed: $failed");
        wp_send_json_success([
            'processed' => $processed,
            'failed' => $failed
        ]);
        
    } catch (Exception $e) {
        JES_Logger::error("Reindex failed: " . $e->getMessage());
        wp_send_json_error([
            'message' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
    }
}
*/
// In your main plugin file
add_action('wp_ajax_jes_start_batch', 'jes_handle_start_batch');
add_action('wp_ajax_jes_process_batch', 'jes_handle_process_batch');

function jes_handle_start_batch() {
    try {
        check_ajax_referer('jes-admin-nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            throw new Exception('Permission denied');
        }
        
        // Clear any previous progress
        update_option('jes_batch_progress', [
            'processed' => 0,
            'failed' => 0,
            'current_page' => 1,
            'total_jobs' => JES_Database::get_jobs_count()
        ]);
        
        wp_send_json_success([
            'message' => 'Batch initialized',
            'total_jobs' => JES_Database::get_jobs_count()
        ]);
        
    } catch (Exception $e) {
        wp_send_json_error(['message' => $e->getMessage()]);
    }
}

function jes_handle_process_batch() {
    try {
        check_ajax_referer('jes-admin-nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            throw new Exception('Permission denied');
        }
        
        $progress = get_option('jes_batch_progress', [
            'processed' => 0,
            'failed' => 0,
            'current_page' => 1,
            'total_jobs' => 0
        ]);
        
        $batch_size = 10;
        $jobs = JES_Database::get_jobs_batch($progress['current_page'], $batch_size);
        
        $batch_results = [
            'processed' => 0,
            'failed' => 0,
            'errors' => []
        ];
        
        foreach ($jobs as $job_id) {
            try {
                // Verify job exists
                if (!get_post_status($job_id)) {
                    throw new Exception("Job $job_id does not exist");
                }
                
                $content = JES_Embeddings::prepare_job_content($job_id);
                $embedding = JES_Embeddings::generate_embedding($content);
                
                if (!JES_Database::save_embedding($job_id, $embedding)) {
                    throw new Exception("Failed to save embedding");
                }
                
                $batch_results['processed']++;
                
            } catch (Exception $e) {
                $batch_results['failed']++;
                $batch_results['errors'][$job_id] = $e->getMessage();
                JES_Logger::error("Job $job_id failed: " . $e->getMessage());
            }
        }
        
        // Update progress
        $progress['processed'] += $batch_results['processed'];
        $progress['failed'] += $batch_results['failed'];
        $progress['current_page']++;
        update_option('jes_batch_progress', $progress);
        
        $completed = ($progress['processed'] + $progress['failed']) >= $progress['total_jobs'];
        
        wp_send_json_success([
            'processed' => $batch_results['processed'],
            'failed' => $batch_results['failed'],
            'errors' => $batch_results['errors'],
            'completed' => $completed,
            'message' => sprintf('Processed batch %d', $progress['current_page'] - 1)
        ]);
        
    } catch (Exception $e) {
        wp_send_json_error([
            'message' => $e->getMessage(),
            'trace' => defined('WP_DEBUG') && WP_DEBUG ? $e->getTraceAsString() : null
        ]);
    }
}
function jes_handle_get_logs() {
    check_ajax_referer('jes-admin-nonce', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Unauthorized']);
    }
    
    $logs = JES_Logger::get_logs(200);
    wp_send_json_success(['logs' => $logs]);
}






