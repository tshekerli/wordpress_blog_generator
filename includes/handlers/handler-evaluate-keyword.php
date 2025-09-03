<?php
defined('ABSPATH') or die('No script kiddies please!');

// New handler function for keyword evaluation

function aig_evaluate_keyword_handler() {
    // Get parameters from POST request
    $model = sanitize_text_field($_POST['model'] ?? 'gpt-4.1-2025-04-14'); // Default to a capable model
    $keyword = sanitize_text_field($_POST['keyword'] ?? '');
    $language = sanitize_text_field($_POST['language'] ?? 'English');
    $desired_section_count = intval($_POST['desired_section_count'] ?? 8); // Default to 5 if not provided

    if (empty($keyword)) {
        wp_send_json_error('Keyword is required for evaluation.');
        return;
    }
    if ($desired_section_count <= 0) {
        $desired_section_count = 5; // Ensure a positive number, default to 5
    }

    // Construct the prompt for OpenAI
    // Added 'suggested_section_names' to the requested JSON, now with dynamic count and more emphasis
    $evaluation_prompt = "For the keyword '{$keyword}', analyze and provide the following information. All textual content in your response, including all strings within the JSON structure (like intent, audience, tone, and especially all elements within 'key_aspects', 'suggested_title_ideas', and 'suggested_section_names' arrays) MUST be in the **{$language}** language.\n";
    $evaluation_prompt .= "IMPORTANT: For the 'suggested_section_names' key in the JSON response, you MUST provide exactly {$desired_section_count} distinct section name suggestions.\n";
    $evaluation_prompt .= "Respond strictly in JSON format with no additional text before or after the JSON object. The JSON object should have these exact keys:
    'intent' (string in {$language}),
    'audience' (string in {$language}),
    'audience_level' (string in {$language}, e.g., Beginner, Intermediate, Expert),
    'tone' (string in {$language}, e.g., Formal, Friendly, Technical),
    'key_aspects' (array of strings, each in {$language}),
    'suggested_title_ideas' (array of 5-7 strings, each in {$language}),
    'suggested_section_names' (array of exactly {$desired_section_count} strings, these should be concise heading ideas, each in {$language}),
    'suggested_keywords' (array of 15-20 relevant keywords/tags, each in {$language}).
    Example JSON structure (if {$desired_section_count} was 5):
    {
      \"intent\": \"Informational\",
      \"audience\": \"General consumers interested in technology\",
      \"audience_level\": \"Beginner to Intermediate\",
      \"tone\": \"Informative and Engaging\",
      \"key_aspects\": [\"Product features\", \"Comparisons with competitors\", \"User reviews\", \"Pricing and availability\"],
      \"suggested_title_ideas\": [\"Exploring the Best Features of X\", \"X vs Y: Which is Right for You?\", \"A Beginner's Guide to X\"],
      \"suggested_section_names\": [\"Introduction to X\", \"Key Features of X\", \"X in Daily Life\", \"Advanced Tips for X Users\", \"Conclusion and Future of X\"],
      \"suggested_keywords\": [\"keyword1 in {$language}\", \"keyword2 in {$language}\", \"long-tail keyword in {$language}\"]
    }";

    // Call the API using the dispatcher function
    $system_message = "You are an expert content strategist and SEO analyst. Your task is to analyze keywords and provide structured data for content creation planning. CRITICAL: All textual content in the JSON response, including all strings and all elements within arrays (like 'key_aspects', 'suggested_title_ideas', 'suggested_section_names', and 'suggested_keywords'), MUST be in the specified target language. You MUST provide exactly {$desired_section_count} 'suggested_section_names' as requested in the user prompt. Respond ONLY with the JSON object as requested.";

    // Always use OpenAI for keyword evaluation
    $aig_settings = get_option('aig_settings');
    $openai_api_key = $aig_settings['api_key'] ?? get_option('aig_api_key'); // Fallback for old key storage
    $openai_evaluation_model = 'gpt-4.1-2025-04-14';

    if (empty($openai_api_key)) {
        wp_send_json_error('OpenAI API key not configured for keyword evaluation.');
        return;
    }

    $evaluation_result = aig_call_openai_api($evaluation_prompt, $openai_evaluation_model, $openai_api_key, 2500, 0.5, $system_message);

    if (isset($evaluation_result['error'])) {
        error_log('AIG Keyword Evaluation Error: ' . $evaluation_result['error'] . ' for keyword: ' . $keyword);
        wp_send_json_error('Failed to evaluate keyword: ' . $evaluation_result['error']);
        return;
    }

    $raw_response_content = $evaluation_result['content'];
    // Log the raw response for debugging
    error_log('AIG Keyword Evaluation - Raw AI Response for "' . $keyword . '": ' . $raw_response_content);

    // Attempt to parse the JSON response
    // Remove potential markdown code block fences if AI adds them
    $cleaned_response_content = preg_replace('/^```json\s*|\s*```$/s', '', $raw_response_content); // Added /s modifier
    $parsed_data = json_decode($cleaned_response_content, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('AIG Keyword Evaluation - JSON Parse Error: ' . json_last_error_msg() . '. Cleaned content was: ' . $cleaned_response_content);
        wp_send_json_error('Failed to parse evaluation data from AI. Error: ' . json_last_error_msg() . '. Raw response (cleaned): ' . $cleaned_response_content);
        return;
    }
    
    // Validate expected keys
    $required_keys = ['intent', 'audience', 'audience_level', 'tone', 'key_aspects', 'suggested_title_ideas', 'suggested_section_names', 'suggested_keywords'];
    foreach ($required_keys as $key) {
        if (!isset($parsed_data[$key])) {
            error_log('AIG Keyword Evaluation - Missing Key: ' . $key . '. Parsed data: ' . print_r($parsed_data, true));
            wp_send_json_error('Evaluation data from AI is incomplete. Missing key: ' . $key . '. Please check AI response format.');
            return;
        }
    }

    wp_send_json_success($parsed_data);
}