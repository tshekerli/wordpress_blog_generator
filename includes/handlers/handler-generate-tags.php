<?php
defined('ABSPATH') or die('No script kiddies please!');

function aig_generate_tags()
{
    // $model = sanitize_text_field($_POST['model'] ?? 'gpt-4o'); // Model no longer needed here
    $data_json = stripslashes($_POST['data'] ?? '{}');
    $data = json_decode($data_json, true);
    // $custom_prompt_template = sanitize_text_field($_POST['prompt'] ?? ''); // Custom prompt template no longer used directly for API call

    $evaluation_data = $data['evaluation_data'] ?? null;
    $language_for_processing = $data['language'] ?? 'English'; // For Azeri transliteration
    $google_suggest_keywords_string = $data['keywords'] ?? ''; // From JS, Google Suggest

    $final_tags_array = [];

    // Get keywords from evaluation data
    if ($evaluation_data && isset($evaluation_data['suggested_keywords']) && is_array($evaluation_data['suggested_keywords'])) {
        $final_tags_array = array_merge($final_tags_array, $evaluation_data['suggested_keywords']);
    }

    // Get keywords from Google Suggest (passed in $data['keywords'])
    if (!empty($google_suggest_keywords_string)) {
        $google_suggest_arr = array_map('trim', explode(',', $google_suggest_keywords_string));
        $final_tags_array = array_merge($final_tags_array, $google_suggest_arr);
    }

    // Sanitize, make unique (case-insensitive), and filter empty tags
    $final_tags_array = array_map('sanitize_text_field', $final_tags_array);
    $final_tags_array = array_map('trim', $final_tags_array);
    $final_tags_array = array_filter($final_tags_array, function($tag) {
        return !empty($tag);
    });
    // To make unique case-insensitively, convert to common case (e.g., lower), get unique, then re-capitalize.
    // However, ucwords will be applied later, so just making them unique after lowercasing is fine for the unique check.
    $unique_lowercase_tags = array_unique(array_map('strtolower', $final_tags_array));
    
    // Rebuild array with original casing based on unique lowercase, preferring first encountered casing.
    // This is a bit complex; simpler to just use the unique lowercase array and then ucwords them.
    $capitalized_tags_array = array_map(function($tag) {
        return ucwords($tag); // ucwords works on already lowercased strings
    }, $unique_lowercase_tags);


    if (empty($capitalized_tags_array)) {
        error_log('AIG Generate Tags - No keywords found from evaluation data or Google Suggest.');
        wp_send_json_error('No keywords available to generate tags.');
        return;
    }
    
    $tags_string = implode(', ', $capitalized_tags_array);
    error_log("AIG Generate Tags - Combined and processed tags: " . $tags_string);

    // Apply Azeri transliteration if applicable
    if (strtolower($language_for_processing) === 'azeri') {
        $transliteration_map = array(
            'Ə' => 'E', 'ə' => 'e',
            'Ş' => 'S', 'ş' => 's',
            'İ' => 'I', 'ı' => 'i',
            'Ç' => 'C', 'ç' => 'c',
            'Ü' => 'U', 'ü' => 'u',
            'Ö' => 'O', 'ö' => 'o',
            'Ğ' => 'G', 'ğ' => 'g'
        );

        // $capitalized_tags_array already contains the unique, capitalized tags.
        $tags_to_transliterate = $capitalized_tags_array;
        $combined_tags_az = [];

        foreach ($tags_to_transliterate as $tag_az) {
            if (!empty($tag_az)) {
                $combined_tags_az[] = $tag_az;
                $transliterated_tag_az = strtr($tag_az, $transliteration_map);
                if ($transliterated_tag_az !== $tag_az) {
                    // Ensure the transliterated version is also capitalized correctly
                    $combined_tags_az[] = ucwords(strtolower(trim($transliterated_tag_az)));
                }
            }
        }
        // Make unique again after potential new additions from transliteration, then filter empty
        $combined_tags_az = array_filter(array_unique(array_map('strtolower', $combined_tags_az)));
        $combined_tags_az = array_map('ucwords', $combined_tags_az); // Re-capitalize

        shuffle($combined_tags_az);
        $tags_string = implode(', ', $combined_tags_az);
        error_log("AIG Generate Tags - Azeri tags processed: " . $tags_string);
    }

    wp_send_json_success(array('tags' => $tags_string));
}