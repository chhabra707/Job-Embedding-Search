<?php
class JES_Admin {
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'add_admin_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_admin_assets']);
    }

    public static function add_admin_menu() {
        add_menu_page(
            'Job Embedding Search',
            'Job Search AI',
            'manage_options',
            'job-embedding-search',
            [__CLASS__, 'render_admin_page'],
            'dashicons-search'
        );

        add_submenu_page(
            'job-embedding-search',
            'Settings',
            'Settings',
            'manage_options',
            'job-embedding-search',
            [__CLASS__, 'render_admin_page']
        );

        add_submenu_page(
            'job-embedding-search',
            'Logs',
            'Logs',
            'manage_options',
            'job-embedding-search-logs',
            [__CLASS__, 'render_logs_page']
        );
    }

    public static function register_settings() {
        // Register all settings
        register_setting('jes_settings', 'jes_openai_key');
        register_setting('jes_settings', 'jes_embedding_model');
        register_setting('jes_settings', 'jes_embedding_dimensions');
        register_setting('jes_settings', 'jes_completion_model');
        // NEW SETTINGS
        register_setting('jes_settings', 'jes_temperature');
        register_setting('jes_settings', 'jes_max_tokens');
        // API Settings Section
        add_settings_section(
            'jes_api_section',
            'OpenAI API Settings',
            [__CLASS__, 'render_api_section'],
            'job-embedding-search'
        );

        // Settings Fields
        add_settings_field(
            'jes_openai_key',
            'API Key',
            [__CLASS__, 'render_api_key_field'],
            'job-embedding-search',
            'jes_api_section'
        );

        add_settings_field(
            'jes_embedding_model',
            'Embedding Model',
            [__CLASS__, 'render_embedding_model_field'],
            'job-embedding-search',
            'jes_api_section'
        );

        add_settings_field(
            'jes_embedding_dimensions',
            'Embedding Dimensions',
            [__CLASS__, 'render_dimensions_field'],
            'job-embedding-search',
            'jes_api_section'
        );

        add_settings_field(
            'jes_completion_model',
            'Completion Model',
            [__CLASS__, 'render_completion_model_field'],
            'job-embedding-search',
            'jes_api_section'
        );
        add_settings_field(
            'jes_temperature',
            'Response Temperature',
            [__CLASS__, 'render_temperature_field'],
            'job-embedding-search',
            'jes_api_section'
        );

        add_settings_field(
            'jes_max_tokens',
            'Max Response Tokens',
            [__CLASS__, 'render_max_tokens_field'],
            'job-embedding-search',
            'jes_api_section'
        );
		
    }

    public static function render_admin_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <form action="options.php" method="post">
                <?php
                settings_fields('jes_settings');
                do_settings_sections('job-embedding-search');
                submit_button('Save Settings');
                ?>
            </form>
            
            <div class="jes-tools">
                <h2>Batch Reindexing</h2>
                <div class="jes-batch-controls">
                    <button id="jes-start-batch" class="button button-primary">Start Batch</button>
                    <button id="jes-pause-batch" class="button" disabled>Pause</button>
                    <span id="jes-batch-status">Ready</span>
                    <div class="jes-batch-stats">
                        <span>Processed: <span id="jes-processed-count">0</span></span>
                        <span>Failed: <span id="jes-failed-count">0</span></span>
                        <span>Remaining: <span id="jes-remaining-count"><?php echo JES_Database::get_jobs_count(); ?></span></span>
                    </div>
                </div>
                <div id="jes-batch-progress">
                    <div class="jes-progress-bar">
                        <div class="jes-progress" style="width: 0%"></div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function render_logs_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $logs = JES_Logger::get_logs(200);
        ?>
        <div class="wrap">
            <h1>Job Search AI - Logs</h1>
            
            <?php if (empty($logs)): ?>
                <p>No logs found.</p>
            <?php else: ?>
                <div class="jes-logs-container">
                    <pre><?php echo esc_html(implode("\n", $logs)); ?></pre>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public static function render_api_section() {
        echo '<p>Configure your OpenAI API settings below.</p>';
        echo '<p><strong>Embedding Model</strong>: Converts text to vectors. Higher dimensions capture more detail but use more storage.</p>';
        echo '<p><strong>Completion Model</strong>: Generates answers to queries. Larger models are smarter but more expensive.</p>';
    }

    public static function render_api_key_field() {
        $value = get_option('jes_openai_key');
        echo '<input type="password" name="jes_openai_key" value="' . esc_attr($value) . '" class="regular-text">';
        echo '<p class="description">Get your API key from <a href="https://platform.openai.com/api-keys" target="_blank">OpenAI</a></p>';
    }

    public static function render_embedding_model_field() {
        $value = get_option('jes_embedding_model', 'text-embedding-3-small');
        $models = [
            'text-embedding-3-small' => 'text-embedding-3-small (recommended)',
            'text-embedding-3-large' => 'text-embedding-3-large',
            'text-embedding-ada-002' => 'text-embedding-ada-002 (legacy)'
        ];
        
        echo '<select name="jes_embedding_model" id="jes_embedding_model">';
        foreach ($models as $id => $label) {
            echo '<option value="' . esc_attr($id) . '" ' . selected($value, $id, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">Model used to create vector representations of job postings</p>';
    }

    public static function render_dimensions_field() {
        $value = get_option('jes_embedding_dimensions', '');
        echo '<input type="number" name="jes_embedding_dimensions" value="' . esc_attr($value) . '" 
              min="256" max="3072" step="256" id="jes_dimensions_input">';
        echo '<p class="description">Optional: Set dimensions (256-3072). Higher values capture more nuance but use more space.</p>';
        
        // Add JavaScript to handle model-specific dimension limits
        echo '<script>
        jQuery(document).ready(function($) {
            $("#jes_embedding_model").change(function() {
                if ($(this).val() === "text-embedding-3-large") {
                    $("#jes_dimensions_input").attr("max", "3072");
                } else {
                    $("#jes_dimensions_input").attr("max", "1536");
                }
            }).trigger("change");
        });
        </script>';
    }

    public static function render_completion_model_field() {
        $value = get_option('jes_completion_model', 'gpt-3.5-turbo');
        $models = [
            'gpt-4-turbo' => 'GPT-4 Turbo (most capable)',
            'gpt-4' => 'GPT-4',
            'gpt-3.5-turbo' => 'GPT-3.5 Turbo (recommended)',
            'gpt-3.5-turbo-16k' => 'GPT-3.5 Turbo 16k (longer context)'
        ];
        
        echo '<select name="jes_completion_model">';
        foreach ($models as $id => $label) {
            echo '<option value="' . esc_attr($id) . '" ' . selected($value, $id, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">Model used for generating answers to search queries</p>';
    }
    public static function render_temperature_field() {
        $value = get_option('jes_temperature', '0.7');
        $options = [
            '0.1' => '0.1 (Most deterministic)',
            '0.3' => '0.3 (Precise)',
            '0.5' => '0.5 (Balanced)',
            '0.7' => '0.7 (Recommended)',
            '0.9' => '0.9 (Creative)',
            '1.0' => '1.0 (Maximum randomness)'
        ];
        
        echo '<select name="jes_temperature">';
        foreach ($options as $val => $label) {
            echo '<option value="' . esc_attr($val) . '" ' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">Controls response randomness (0.1-1.0). Lower values give more focused answers.</p>';
    }

    public static function render_max_tokens_field() {
        $value = get_option('jes_max_tokens', '500');
        $options = [
            '200' => '200 (Very short)',
            '300' => '300 (Short)',
            '500' => '500 (Recommended)',
            '750' => '750 (Detailed)',
            '1000' => '1000 (Long)',
            '1500' => '1500 (Very long)'
        ];
        
        echo '<select name="jes_max_tokens">';
        foreach ($options as $val => $label) {
            echo '<option value="' . esc_attr($val) . '" ' . selected($value, $val, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">Maximum length of AI responses in tokens (1 token ≈ 4 characters).</p>';
        
        // Dynamic JavaScript to adjust options based on model selection
        echo '<script>
        jQuery(document).ready(function($) {
            function updateMaxTokens() {
                const model = $("select[name=\'jes_completion_model\']").val();
                const $maxTokens = $("select[name=\'jes_max_tokens\']");
                
                // GPT-4 has higher token limits
                if (model.includes("gpt-4")) {
                    $maxTokens.append(\'<option value="2000">2000 (GPT-4 long)</option>\');
                    $maxTokens.append(\'<option value="4000">4000 (GPT-4 very long)</option>\');
                } else {
                    $maxTokens.find("option[value=\'2000\'], option[value=\'4000\']").remove();
                }
            }
            
            $("select[name=\'jes_completion_model\']").change(updateMaxTokens);
            updateMaxTokens();
        });
        </script>';
    }
    public static function enqueue_admin_assets($hook) {
        if (strpos($hook, 'job-embedding-search') === false) {
            return;
        }
        
        wp_enqueue_style('jes-admin', JES_PLUGIN_URL . 'assets/css/admin.css');
        wp_enqueue_script('jes-admin', JES_PLUGIN_URL . 'assets/js/admin.js', ['jquery'], null, true);
        
        wp_localize_script('jes-admin', 'jes_admin', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('jes-admin-nonce'),
            'processing' => __('Processing...', 'job-embedding-search'),
            'completed' => __('Completed!', 'job-embedding-search'),
            'error' => __('Error occurred', 'job-embedding-search')
        ]);
    }
}