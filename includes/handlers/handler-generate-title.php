<?php
defined('ABSPATH') or die('No script kiddies please!');

function aig_generate_title()
{
    // Sanitize inputs
    $model = sanitize_text_field($_POST['model'] ?? 'gpt-4o');
    $language = sanitize_text_field($_POST['language'] ?? 'English');
    $sections_string = sanitize_text_field($_POST['sections_string'] ?? ''); // These are the generated section names/headings

    $evaluation_data_json = stripslashes($_POST['evaluation_data'] ?? '{}');
    $evaluation_data = json_decode($evaluation_data_json, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('AIG Generate Title - JSON Parse Error for evaluation_data: ' . json_last_error_msg());
        wp_send_json_error('Invalid evaluation data provided.');
        return;
    }

    // Style and Tone from POST, fallback to evaluation_data.tone, then 'Neutral'
    // Ensure $evaluation_data is an array before trying to access 'tone'
    $eval_tone = isset($evaluation_data['tone']) && is_string($evaluation_data['tone']) ? $evaluation_data['tone'] : 'Neutral';
    $style_setting = sanitize_text_field($_POST['style'] ?? $eval_tone);
    $tone_setting = sanitize_text_field($_POST['tone'] ?? $eval_tone);

    $suggested_titles_array = isset($evaluation_data['suggested_title_ideas']) && is_array($evaluation_data['suggested_title_ideas']) ? $evaluation_data['suggested_title_ideas'] : [];

    // Prepare section names from sections_string for the prompt
    $section_names_for_prompt_list = [];
    if (!empty($sections_string)) {
        $lines = explode("\n", $sections_string);
        foreach ($lines as $line) {
            // Remove potential markdown list/header prefixes (e.g., "## ", "- ") and trim
            $clean_line = trim(preg_replace('/^(#+\s*|-\s*|\*\s*|\d+\.\s*)/', '', $line));
            if (!empty($clean_line)) {
                $section_names_for_prompt_list[] = $clean_line;
            }
        }
    }

    if (empty($section_names_for_prompt_list)) {
        wp_send_json_error('Generated section names (from sections_string) are required to select a title.');
        return;
    }

    if (empty($suggested_titles_array)) {
        wp_send_json_error('Suggested title ideas (from evaluation_data) are required to select a title.');
        return;
    }

    $clean_suggested_titles = array_map(function($idea) {
        return is_string($idea) ? trim(str_replace('"', '', $idea)) : ''; // Remove quotes from individual ideas
    }, $suggested_titles_array);
    
    // Filter out any empty strings that might result from trimming, etc.
    $clean_suggested_titles = array_filter($clean_suggested_titles, function($title) {
        return !empty($title);
    });

    if (empty($clean_suggested_titles)) {
        wp_send_json_error('No valid suggested title ideas found after cleaning.');
        return;
    }
    
    // Re-index array after filter
    $clean_suggested_titles = array_values($clean_suggested_titles);
    $suggested_titles_string_for_prompt = '["' . implode('", "', $clean_suggested_titles) . '"]'; // Present as a JSON-like array string

    // Construct the prompt
    $prompt = "You are an expert AI copywriter. Your task is to select the most suitable title for an article in the {$language} language.\n\n";
    $prompt .= "Consider the following article sections (headings):\n";
    foreach ($section_names_for_prompt_list as $section_name) {
        $prompt .= "- " . htmlspecialchars($section_name, ENT_QUOTES, 'UTF-8') . "\n";
    }
    $prompt .= "\n";

    $prompt .= "Here is a list of suggested title ideas: {$suggested_titles_string_for_prompt}\n\n";
    
    $prompt .= "Based on the provided article sections and the list of suggested titles, please choose the ONE title from the suggestions that best fits the article's content and structure. ";
    $prompt .= "The chosen title should be engaging and accurately reflect the topic indicated by the sections.\n";
    $prompt .= "The desired style for the title is '" . htmlspecialchars($style_setting, ENT_QUOTES, 'UTF-8') . "' and the tone should be '" . htmlspecialchars($tone_setting, ENT_QUOTES, 'UTF-8') . "'.\n\n";
    $prompt .= "IMPORTANT: The final title you provide MUST be in the {$language} language. If the best fitting title you select from the suggestions is not already in {$language}, you MUST translate it to {$language} before responding.\n";
    $prompt .= "Respond with ONLY the chosen (and potentially translated) title text in {$language}. Do not add any explanations, prefixes (e.g., 'Title:'), or quotation marks around your final response. Your entire response should be just the selected title in {$language}.";

    error_log("AIG Generate Title - AI to pick title. Lang: {$language}, Style: {$style_setting}, Tone: {$tone_setting}. Prompt (first 300 chars): " . substr($prompt, 0, 300));

    // System message for the API call
    $system_message_title = "You are an AI assistant specialized in selecting the most appropriate title from a given list of suggestions, based on provided article section names and desired style/tone. Your primary instruction is to ensure the final title you output is in the specified target language. If the best title from the suggestions is not in the target language, you must translate it. Your response must be only the selected (and translated, if necessary) title text, in the target language, without any additional formatting or explanations.";

    // API call - adjust max_tokens as needed, 150 should be plenty for a title.
    $api_result = aig_call_selected_api($prompt, $model, 2000, 0.7, $system_message_title);

    if (isset($api_result['error'])) {
        wp_send_json_error('Failed to generate title via API: ' . $api_result['error']);
        return;
    }

    $generated_title = trim($api_result['content'] ?? '');
    $generated_title = trim($generated_title, '"'); // Remove quotes if AI adds them

    if (empty($generated_title)) {
        wp_send_json_error('API returned an empty title.');
        return;
    }
    
    wp_send_json_success(array('title' => $generated_title));
}