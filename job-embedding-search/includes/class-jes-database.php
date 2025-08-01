<?php
class JES_Database {
    const TABLE_NAME = 'job_embeddings';

    public static function activate() {
    global $wpdb;
    $table_name = self::get_table_name();
    $charset_collate = $wpdb->get_charset_collate();
	
    $sql = "CREATE TABLE $table_name (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        post_id bigint(20) NOT NULL,
        embedding LONGTEXT NOT NULL,
        last_updated datetime NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY post_id (post_id)
    ) $charset_collate;";
	self::maybe_upgrade_db();
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

        // Add default options
        add_option('jes_openai_key', '');
        add_option('jes_embedding_model', 'text-embedding-3-small');
    }
	
	public static function maybe_upgrade_db() {
		$db_version = get_option('jes_db_version', 0);
		
		if ($db_version < 1) {
			global $wpdb;
			$table_name = self::get_table_name();
			
			// Change embedding column to LONGTEXT
			$wpdb->query("ALTER TABLE $table_name MODIFY embedding LONGTEXT NOT NULL");
			
			update_option('jes_db_version', 1);
		}
	}
    public static function deactivate() {
        // Clean up if needed
    }

    public static function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_NAME;
    }

public static function save_embedding($post_id, $embedding) {
    global $wpdb;
    $table_name = self::get_table_name();
    
    // Validate embedding
    if (!is_array($embedding) || empty($embedding)) {
        JES_Logger::error("Invalid embedding format for post $post_id");
        return false;
    }
    
    // Serialize the embedding array
    $serialized = maybe_serialize($embedding);
    
    // Check size (MySQL LONGTEXT can handle up to 4GB)
    if (strlen($serialized) > 1000000) { // ~1MB as safety limit
        JES_Logger::error("Embedding too large for post $post_id: " . strlen($serialized) . " bytes");
        return false;
    }
    
    $data = [
        'post_id' => $post_id,
        'embedding' => $serialized,
        'last_updated' => current_time('mysql')
    ];
    
    $format = ['%d', '%s', '%s'];
    
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table_name WHERE post_id = %d", $post_id
    ));
    
    try {
        if ($existing) {
            $result = $wpdb->update($table_name, $data, ['post_id' => $post_id], $format, ['%d']);
        } else {
            $result = $wpdb->insert($table_name, $data, $format);
        }
        
        if (false === $result) {
            throw new Exception($wpdb->last_error);
        }
        
        return true;
    } catch (Exception $e) {
        JES_Logger::error("Database error saving embedding for post $post_id: " . $e->getMessage());
        return false;
    }
}

    public static function get_all_embeddings() {
        global $wpdb;
        $table_name = self::get_table_name();
        return $wpdb->get_results("SELECT post_id, embedding FROM $table_name", ARRAY_A);
    }
	
	public static function get_jobs_count() {
		global $wpdb;
		return $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'job_listing' AND post_status = 'publish'"
		);
	}

	public static function get_jobs_batch($page = 1, $per_page = 10) {
		$args = [
			'post_type' => 'job_listing',
			'post_status' => 'publish',
			'posts_per_page' => $per_page,
			'paged' => $page,
			'fields' => 'ids',
			'orderby' => 'ID',
			'order' => 'ASC'
		];
		
		return get_posts($args);
	}	
}