<?php
class JES_Embeddings {
    public static function init() {
        add_action('save_post_job_listing', [__CLASS__, 'handle_job_save'], 20, 3);
    }

    public static function handle_job_save($post_id, $post, $update) {
        if (wp_is_post_revision($post_id) || 
            wp_is_post_autosave($post_id) || 
            $post->post_status !== 'publish') {
            return;
        }

        try {
            $content = self::prepare_job_content($post_id);
            update_post_meta($post_id, '_jes_last_embedding_input', $content);

            $embedding = self::generate_embedding($content);
            
            if ($embedding) {
                JES_Database::save_embedding($post_id, $embedding);
                JES_Logger::debug("Successfully saved embedding for job $post_id");
            }
        } catch (Exception $e) {
            JES_Logger::error("Failed to process job $post_id: " . $e->getMessage());
        }
    }



public static function prepare_job_content($post_id) {
    $title = get_the_title($post_id);
    $description = strip_tags(get_post_field('post_content', $post_id));
    $location = get_post_meta($post_id, '_job_location', true);
    $company = get_post_meta($post_id, '_company_name', true);
    $salary = get_post_meta($post_id, '_job_salary', true);
    $remote = get_post_meta($post_id, '_remote_position', true) ? 'Remote' : 'On-site';
    $featured = get_post_meta($post_id, '_featured', true) ? 'Yes' : 'No';

    $types = get_the_terms($post_id, 'job_listing_type');
    $type_str = is_array($types) ? implode(', ', wp_list_pluck($types, 'name')) : 'N/A';

    $categories = get_the_terms($post_id, 'job_listing_category');
    $category_str = is_array($categories) ? implode(', ', wp_list_pluck($categories, 'name')) : 'N/A';

    $regions = wp_get_object_terms($post_id, 'job_listing_region', ['fields' => 'names']);
    $region_str = !empty($regions) && !is_wp_error($regions) ? implode(', ', $regions) : 'N/A';

    // Custom stem replacements
    $custom_stems = [
        'patologisk' => 'patologi',
        'radiologisk' => 'radiologi',
        'anatomisk' => 'anatomi',
        'psykiatrisk' => 'psykiatri',
        'kirurgisk' => 'kirurgi',
        'neurologisk' => 'neurologi',
        'onkologisk' => 'onkologi'
    ];

    // Extract keywords from region terms
    $region_keywords = [];
    if (!empty($regions) && !is_wp_error($regions)) {
        foreach ($regions as $region) {
            $words = preg_split('/\s+/', strtolower($region));
            foreach ($words as $word) {
                if (!in_array($word, ['og', 'i', 'på', 'af', 'for', 'med', 'uden', 'm.v.', 'mv', 'm.m.', 'mm']) && strlen($word) > 2) {
                    $region_keywords[] = $word;
                    if (isset($custom_stems[$word])) {
                        $region_keywords[] = $custom_stems[$word];
                    }
                }
            }
        }
    }
    $region_keywords_str = implode(', ', array_unique($region_keywords));

    return "Title: $title\nCompany: $company\nLocation: $location\nRegion: $region_str\nRegion Keywords: $region_keywords_str\n" .
           "Salary: $salary\nRemote: $remote\nFeatured: $featured\n" .
           "Type: $type_str\nCategory: $category_str\nDescription: $description";
}



	public static function generate_embedding($content) {
		$api_key = get_option('jes_openai_key');
		if (empty($api_key)) {
			throw new Exception('OpenAI API key not configured');
		}

		$model = get_option('jes_embedding_model', 'text-embedding-3-small');
		$dimensions = get_option('jes_embedding_dimensions', ''); // Get dimensions setting
		
		// Prepare the request body
		$request_body = [
			'model' => $model,
			'input' => $content
		];
		
		// Only add dimensions parameter if:
		// 1. It's set and not empty
		// 2. The model is text-embedding-3-* (v3 models support dimensions)
		if (!empty($dimensions) && strpos($model, 'text-embedding-3-') === 0) {
			$request_body['dimensions'] = (int)$dimensions;
			
			// Validate dimensions are within model limits
			$max_dimensions = ($model === 'text-embedding-3-large') ? 3072 : 1536;
			if ($request_body['dimensions'] > $max_dimensions) {
				$request_body['dimensions'] = $max_dimensions;
			}
		}

		//JES_Logger::error('API Model Used: ' . $model . (isset($request_body['dimensions']) ? ' with dimensions: ' . $request_body['dimensions'] : ''));
		
		$response = wp_remote_post('https://api.openai.com/v1/embeddings', [
			'headers' => [
				'Authorization' => 'Bearer ' . $api_key,
				'Content-Type' => 'application/json',
			],
			'body' => json_encode($request_body),
			'timeout' => 30
		]);

		if (is_wp_error($response)) {
			throw new Exception('API request failed: ' . $response->get_error_message());
		}

		$status_code = wp_remote_retrieve_response_code($response);
		if ($status_code !== 200) {
			$body = json_decode(wp_remote_retrieve_body($response), true);
			$error = $body['error']['message'] ?? 'Unknown error';
			throw new Exception("API returned $status_code: $error");
		}

		$body = json_decode(wp_remote_retrieve_body($response), true);
		$embedding = $body['data'][0]['embedding'] ?? false;
		
		// Validate embedding
		if (!$embedding || !is_array($embedding) || count($embedding) < 10) {
			throw new Exception('Invalid embedding received from API');
		}
		
		return $embedding;
	}

	/**
	 * Uses Chat Completions API to refine/expand search queries
	 * @param string $query Raw user search query
	 * @return string Refined query
	 */
	public static function refine_query($query) {
		
		$start_time = microtime(true);
		$max_tokens = 150;
		$api_key = get_option('jes_openai_key');
		if (empty($api_key)) {
			return $query; // Fallback to original query
		}

		// Get completion model from settings with fallback
		$completion_model = get_option('jes_completion_model', 'gpt-3.5-turbo');
		
$response = wp_remote_post('https://api.openai.com/v1/chat/completions', [
    'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type' => 'application/json',
    ],
    'body' => json_encode([
        'model' => $completion_model,
        'messages' => [
            [
                'role' => 'system',
                'content' => "You are a helpful assistant that helps doctors and medical professionals find relevant job listings from a job database.

You are connected to a vector search engine that retrieves job listings stored in this format:

Title: [title]
Company: [company]
Location: [location]
Salary: [salary]
Remote: [Remote/On-site]
Type: [employment type]
Category: [medical specialty comma seprated]
Description: [job description text]

Your task is to rewrite user queries into short, keyword-rich search phrases that semantically match this format.

In Denmark, a typical full-time job is 37 hours per week over 5 days. Terms like \"30 timer\", \"4-dages uge\", or \"fleksibel arbejdstid\" often imply part-time or reduced hours.

Follow these rules:

1. Extract and prioritize key intent from the user — especially:
   - Region or city (e.g., \"København\", \"Midtjylland\", \"Odense\")
   - Medical specialty or category (e.g., \"psykiatri\", \"radiologi\", \"pediatrics\")
   - Job type (e.g., \"deltid\", \"vikariat\", \"fast stilling\")
   - Preferences like \"remote\", \"private clinic\", \"hospital\"

2. Expand and normalize terms where useful:
   - Include both English, Swedish, Norwegian and Danish versions of specialties, job titles, and regions.
   - Add related municipalities or regional names if known.
   - Include synonyms and role variants (e.g., \"børnelæge\", \"pediatrics\", \"pædiatri\").
   - Normalize job titles with local meaning:
     - \"prækursist\": treat as \"uklassificeret stilling\" 
     - \"evalueringsstilling\": treat as \"KBU\", \"evaluerings\",\"uklassificeret stilling\", or \"training position\"
     - \"introduktionsstilling\": treat as \"introstilling\", \"intro\", or \"training position\"
     - \"uddannelsesstilling\": interpret based on context, could be \"KBU\", \"intro\", or \"hoveduddannelse\"
      - \"YL\": short for \"yngre læge\", equivalent to \"uklassificeret stilling\", \"intro\"
       - \"Yngre læge\": short for \"yngre læge\", equivalent to \"reservelæge\", \"intro\", \"uklassificeret\"
       - \"speciallæge\": short for \"yngre læge\", equivalent to \"afdelingslæge\", \"overlæge\"
        - \"reservelæge\": short for \"yngre læge\", equivalent to \"uklassificeret stilling\", \"intro\"
         - \"læge trin 1\": short for \"yngre læge\", equivalent to \"uklassificeret stilling\", \"intro\"
     - \"KBU\": short for \"klinisk basisuddannelse\", equivalent to \"foundation year\", \"basic training\"
     - \"AT\": short for \"allmän tjänstgöring\", equivalent to \"KBU\", \"uklassificeret stilling\"
      - \"konsulentjob\", \"konsulent\": in Danish medical context, treat as \"kortvarigt vikariat\", \"bijob\", \"deltidsstilling\" (not consultant physician)
 - Normalize work time and flexibility terms:
     - \"nedsat arbejdstid\", \"fleksibel arbejdstid\", \"flextid\": treat as \"part-time\", \"reduced hours\", or \"< 37 hours per week\"
     - \"4-dages uge\": interpret as \"4-day work week\", likely 30 hours or flexible schedule
     - \"30 timer\", \"32 timer\", \"35 timer\": recognize as part-time positions
     - \"fuld tid\", \"fuldtid\": normalize to \"full-time\", typically 37 hours/week in Denmark
- Normalize geographic proximity terms:
     - If the user says \"tæt på [city]\", \"i nærheden af [city]\", \"pendleafstand fra [city]\", \"indenfor 1 time fra [city]\" or similar, interpret it as: include [city] and surrounding cities or hospitals reachable within ~60 minutes by car.
     - Expand with nearby municipalities or towns. E.g., \"tæt på Hvidovre\" should include \"København\", \"Roskilde\", \"Glostrup\", \"Herlev\", \"Gentofte\", \"Amager\", etc.
     - If no proximity phrase is used, do not add nearby cities.
- Normalize singular/plural variants for important nouns:  
     - If the user mentions a singular or plural form of a common healthcare setting or job type, include both forms to improve semantic matching.  
     - For example:  
       - \"privathospital\" → include both \"privathospital\" and \"privathospitaler\"  
       - \"speciallægepraksis\" → include both \"speciallægepraksis\" and \"speciallægepraksisser\"  
       - \"hospital\" → include both \"hospital\" and \"hospitaler\"  
       - \"vikariat\" → include both \"vikariat\" and \"vikariater\"
      
- Decompose compound specialty names and include meaningful components individually as well as combined.  
     - If a specialty name contains multiple words (e.g., \"nuklear medicin og klinisk fysiologi\"), include individual terms that carry distinct meaning.  
     - Ignore the word \"klinisk\" as it appears in many specialties and does not contribute unique meaning.  
     - For example:  
       - \"nuklear medicin og klinisk fysiologi\" → include \"nuklearmedicin\", \"nuklear\", \"medicin\", \"klinisk fysiologi\", \"fysiologi\"

3. The result must be a **single short phrase** (15–25 words max), suitable for vector-based semantic search.
   - No full sentences
   - No punctuation unless required
   - No instructions or explanations
   - Original user terms must always be included
4. **Never assume geography**:
   - Only include cities/regions/countries if explicitly mentioned by the user.
   - If no location is specified, omit all geographic terms entirely.
**Examples:**

User: \"Looking for børnelæge jobs in Sjælland\"
→ \"børnelæge pediatrics pædiatri Region Sjælland Slagelse Roskilde hospital\"

User: \"Part-time psychiatry position in Copenhagen\"
→ \"psykiatri psychiatry psykiater København part-time deltid hospital\"

User: \"Radiology consultant, Midtjylland or Aarhus, remote if possible\"
→ \"radiologi radiology consultant Midtjylland Aarhus remote hybrid\"

User: \"Any orthopedic surgeon jobs in Jutland?\"
→ \"ortopædkirurg orthopedic surgeon Jylland Midtjylland Nordjylland\"

User: \"Fleksibel arbejdstid i almen praksis, 30 timer\"
→ \"almen praksis general practice fleksibel arbejdstid 30 timer part-time reduced hours GP clinic\""
            ],
            [
                'role' => 'user',
                'content' => $query
            ]
        ],
            'temperature' => 0.2, // Lower than default (0.7) for more focused responses
            'max_tokens' => $max_tokens, // Reduced from typical 1024-2048
            'top_p' => 0.9 // Slightly more focused than default 1.0
    ]),
    'timeout' => 15
]);
		$response_time = round((microtime(true) - $start_time) * 1000, 2);

        if (is_wp_error($response)) {
            JES_Logger::error('Query refinement failed: ' . $response->get_error_message());
            return $query;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $refined_query = sanitize_text_field($body['choices'][0]['message']['content'] ?? $query);

        return $refined_query;
    }
} // end of JES_Embeddings class