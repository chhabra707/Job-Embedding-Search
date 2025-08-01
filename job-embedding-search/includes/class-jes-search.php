<?php
class JES_Search {
    public static function init() {
        add_shortcode('job_search', [__CLASS__, 'shortcode']);
        add_action('wp_ajax_jes_search', [__CLASS__, 'ajax_search']);
        add_action('wp_ajax_nopriv_jes_search', [__CLASS__, 'ajax_search']);
    }

    public static function shortcode($atts) {
        wp_enqueue_style('jes-search', JES_PLUGIN_URL . 'assets/css/search.css');
        wp_enqueue_script('jes-search', JES_PLUGIN_URL . 'assets/js/search.js', ['jquery'], time(), true);
        
        wp_localize_script('jes-search', 'jes_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('jes-search-nonce')
        ]);

        ob_start();
        ?>
        <div class="jes-search-container">
            <form class="jes-search-form">
                <input type="text" name="query" placeholder="Søg efter jobs..." required>
                <button type="submit">Søg</button>
            </form>
            <div class="jes-results-container"></div>
        </div>
        <?php
        return ob_get_clean();
    }

	public static function ajax_search() {
		check_ajax_referer('jes-search-nonce', 'nonce');

		try {
			$original_query = sanitize_text_field($_POST['query'] ?? '');
			$limit = absint($_POST['limit'] ?? 5);
			
			if (empty($original_query)) {
				throw new Exception('Search query is empty');
			}

			$refined_query = JES_Embeddings::refine_query($original_query);
			$ai_intro = self::generate_intro_comment($refined_query);
			JES_Logger::log("QUERY_TRANSFORM: Original: '$original_query' → Refined: '$refined_query'");
$jobs = self::search_jobs($refined_query, $limit);

$relevant_jobs = array_filter($jobs, function($job) {
    return isset($job['similarity']) && $job['similarity'] >= 50; // in percent
});

if (empty($relevant_jobs)) {
    wp_send_json_success([
        'original_query' => $original_query,
        'refined_query' => $refined_query,
        'jobs' => [],
        'intro' => 'Vi fandt desværre ingen stillinger med høj relevans for din søgning. Prøv evt. med mere generelle eller alternative søgeord.'
    ]);
    return;
}

wp_send_json_success([
    'original_query' => $original_query,
    'refined_query' => $refined_query,
    'jobs' => $relevant_jobs,
    'intro' => $ai_intro
]);
			
		} catch (Exception $e) {
			JES_Logger::error("Search failed: " . $e->getMessage());
			wp_send_json_error(['message' => $e->getMessage()]);
		}
	}

	public static function search_jobs($refined_query, $limit = 7) {
		// Start timing
		$start_time = microtime(true);
		
		try {
			// Step 1: Generate embedding
			$embedding_start = microtime(true);
			$query_embedding = JES_Embeddings::generate_embedding($refined_query);
			$embedding_time = round((microtime(true) - $embedding_start) * 1000, 2);
			
			if (!$query_embedding) {
				throw new Exception('Failed to generate query embedding');
			}

			// Step 2: Get all embeddings
			$db_start = microtime(true);
			$embeddings = JES_Database::get_all_embeddings();
			$db_time = round((microtime(true) - $db_start) * 1000, 2);
			
			if (empty($embeddings)) {
				return [];
			}

	// Step 3: Process similarity
$similarity_start = microtime(true);
$results = [];

foreach ($embeddings as $row) {
    $post_embedding = maybe_unserialize($row['embedding']);
    $similarity = self::cosine_similarity($query_embedding, $post_embedding);
    $is_featured = (bool) get_post_meta($row['post_id'], '_featured', true);

    $results[] = [
        'post_id' => $row['post_id'],
        'similarity' => $similarity,
        'is_featured' => $is_featured
    ];
}
$similarity_time = round((microtime(true) - $similarity_start) * 1000, 2);

// Step 4: Sorting
$sort_start = microtime(true);
usort($results, fn($a, $b) => $b['similarity'] <=> $a['similarity']);
$sort_time = round((microtime(true) - $sort_start) * 1000, 2);

// Step 5: Prepare results
$prepare_start = microtime(true);
$jobs = [];

foreach (array_slice($results, 0, $limit) as $result) {
    $post = get_post($result['post_id']);
    if (!$post || $post->post_type !== 'job_listing') continue;

    $categories = get_the_terms($post->ID, 'job_listing_category');
    $category_links = [];
    
    if ($categories && !is_wp_error($categories)) {
        foreach ($categories as $category) {
            $category_links[] = sprintf(
                '<a href="%s">%s</a>',
                esc_url(get_term_link($category)),
                esc_html($category->name)
            );
        }
    }

    $jobs[] = [
        'ID' => $post->ID,
        'title' => get_the_title($post),
        'permalink' => get_permalink($post),
        'company' => wp_strip_all_tags(get_post_meta($post->ID, '_company_name', true)),
        'location' => wp_strip_all_tags(get_post_meta($post->ID, '_job_location', true)),
        'similarity' => round($result['similarity'] * 100, 1),
        'is_featured' => $result['is_featured'],
        'categories' => implode(', ', $category_links),
        'description' => wp_trim_words(strip_tags($post->post_content), 15, '...')
    ];
}
$prepare_time = round((microtime(true) - $prepare_start) * 1000, 2);

			
			// Total time
			$total_time = round((microtime(true) - $start_time) * 1000, 2);
			
			// Log performance metrics
			JES_Logger::log(sprintf(
				"Search performed in %dms | Embedding: %dms | DB: %dms | Similarity: %dms | Sort: %dms | Prepare: %dms | Query: '%s' | Results: %d",
				$total_time,
				$embedding_time,
				$db_time,
				$similarity_time,
				$sort_time,
				$prepare_time,
				$refined_query,
				count($jobs)
			));
			
			return $jobs;
			
		} catch (Exception $e) {
			$total_time = round((microtime(true) - $start_time) * 1000, 2);
			JES_Logger::log(sprintf(
				"Search failed after %dms | Error: %s | Query: '%s'",
				$total_time,
				$e->getMessage(),
				$refined_query
			));
			return [];
		}
	}
    private static function cosine_similarity($vec_a, $vec_b) {
        $dot_product = 0.0;
        $norm_a = 0.0;
        $norm_b = 0.0;
        
        foreach ($vec_a as $i => $val) {
            $dot_product += $val * $vec_b[$i];
            $norm_a += $val * $val;
            $norm_b += $vec_b[$i] * $vec_b[$i];
        }
        
        return $dot_product / (sqrt($norm_a) * sqrt($norm_b));
    }

    
    private static function generate_intro_comment($query) {
        $variations = [
            "Her er nogle relevante jobforslag baseret på din søgning.",
            "Vi har fundet job, der matcher dine interesser.",
            "Jobmuligheder som kunne være noget for dig.",
            "Se hvad vi fandt på baggrund af din søgning.",
            "Her er et udvalg af relevante jobopslag.",
            "Måske disse job kunne være interessante?",
            "Her er job, som matcher dine søgeord.",
            "Et udvalg af jobforslag – måske noget passer dig?",
            "Disse jobopslag kunne være relevante for dig.",
            "Resultater baseret på din søgeforespørgsel."
        ];
        return $variations[array_rand($variations)];
    }
}
