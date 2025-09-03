<?php
defined('ABSPATH') or die('No script kiddies please!');

// New handler function for keyword evaluation
function aig_call_openai_api($prompt, $model, $api_key, $max_tokens = 1500, $temperature = 0.7, $system_message_content = 'You are a helpful assistant.') {
    if (empty($api_key)) {
        error_log('AIG API Call Error: API key is empty.');
        return ['error' => 'API key not configured.'];
    }
    if (empty($prompt)) {
        error_log('AIG API Call Error: Prompt is empty.');
        return ['error' => 'Prompt cannot be empty.'];
    }
    if (empty($model)) {
        error_log('AIG API Call Error: Model is empty.');
        return ['error' => 'Model cannot be empty.'];
    }

    $endpoint = 'https://api.openai.com/v1/chat/completions';
    $body = array(
        'model' => $model,
        'messages' => array(
            array('role' => 'system', 'content' => $system_message_content),
            array('role' => 'user', 'content' => $prompt),
        ),
        'max_tokens' => (int)$max_tokens,
        'temperature' => (float)$temperature,
    );

    $request_args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . trim($api_key),
            'Content-Type' => 'application/json',
        ),
        'body' => wp_json_encode($body),
        'timeout' => 300, // Increased timeout for potentially long API calls
    );

    // Log the request details (excluding API key for security)
    $loggable_body = $body;
    error_log('AIG API Call Request to ' . $endpoint . ' with model ' . $model . ': ' . wp_json_encode($loggable_body));


    $response = wp_remote_post($endpoint, $request_args);

    if (is_wp_error($response)) {
        error_log('AIG API Call WP_Error: ' . $response->get_error_message());
        return ['error' => $response->get_error_message()];
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $result = json_decode($response_body, true);

    error_log('AIG API Call Response Code: ' . $response_code);
    error_log('AIG API Call Response Body: ' . $response_body);


    if ($response_code !== 200) {
        $error_message = 'API request failed with status code ' . $response_code;
        if (isset($result['error']['message'])) {
            $error_message .= ': ' . $result['error']['message'];
        }
        error_log('AIG API Call Error: ' . $error_message);
        return ['error' => $error_message];
    }

    if (empty($result['choices'][0]['message']['content'])) {
        error_log('AIG API Call Error: No content in API response or unexpected structure.');
        return ['error' => 'No content in API response or unexpected structure.'];
    }

    return ['content' => trim($result['choices'][0]['message']['content'])];
}
function aig_call_gemini_api($prompt, $model, $api_key, $max_tokens = 8192, $temperature = 0.7) {
    if (empty($api_key)) {
        error_log('AIG Gemini API Call Error: API key is empty.');
        return ['error' => 'Gemini API key not configured.'];
    }
    if (empty($prompt)) {
        error_log('AIG Gemini API Call Error: Prompt is empty.');
        return ['error' => 'Prompt cannot be empty.'];
    }
    if (empty($model)) {
        error_log('AIG Gemini API Call Error: Model is empty.');
        return ['error' => 'Model cannot be empty.'];
    }

    // Gemini API endpoint structure: models/{model}:generateContent
    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$api_key}";

    $body = array(
        'contents' => array(
            array(
                'parts' => array(
                    array(
                        'text' => $prompt
                    )
                )
            )
        ),
        'generationConfig' => array(
            'temperature' => (float)$temperature,
            'maxOutputTokens' => (int)$max_tokens
        )
    );

    $request_args = array(
        'headers' => array(
            'Content-Type' => 'application/json',
        ),
        'body' => wp_json_encode($body),
        'timeout' => 300, // Increased timeout
    );

    // Log the request details (excluding API key from body as it's in URL)
    error_log('AIG Gemini API Call Request to ' . str_replace($api_key, '[REDACTED_API_KEY]', $endpoint) . ' with model ' . $model . ': ' . wp_json_encode($body));

    $response = wp_remote_post($endpoint, $request_args);

    if (is_wp_error($response)) {
        error_log('AIG Gemini API Call WP_Error: ' . $response->get_error_message());
        return ['error' => $response->get_error_message()];
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);
    $result = json_decode($response_body, true);

    error_log('AIG Gemini API Call Response Code: ' . $response_code);
    error_log('AIG Gemini API Call Response Body: ' . $response_body);

    if ($response_code !== 200) {
        $error_message = 'Gemini API request failed with status code ' . $response_code;
        if (isset($result['error']['message'])) {
            $error_message .= ': ' . $result['error']['message'];
        }
        error_log('AIG Gemini API Call Error: ' . $error_message);
        return ['error' => $error_message];
    }

    // Check for candidates and the first candidate
    if (!isset($result['candidates'][0])) {
        error_log('AIG Gemini API Call Error: No candidates in API response. Full Response: ' . $response_body);
        return ['error' => 'No candidates in Gemini API response.'];
    }

    $candidate = $result['candidates'][0];
    $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';

    // Check for content, parts, and text within the first candidate
    // Also ensure that 'parts' itself is an array and has an element at index 0
    if (isset($candidate['content']['parts']) && is_array($candidate['content']['parts']) && isset($candidate['content']['parts'][0]['text']) && !empty(trim($candidate['content']['parts'][0]['text']))) {
        return ['content' => trim($candidate['content']['parts'][0]['text'])];
    } else {
        // If text is missing or empty, provide a more specific error based on finishReason
        if ($finishReason === 'MAX_TOKENS') {
            error_log('AIG Gemini API Call Error: Generation stopped due to maximum token limit. No text content returned. Full Response: ' . $response_body);
            return ['error' => 'Content generation stopped due to maximum token limit. Try a shorter prompt or adjust model settings.'];
        } elseif ($finishReason === 'SAFETY') {
            error_log('AIG Gemini API Call Error: Content generation stopped due to safety settings. Full Response: ' . $response_body);
            return ['error' => 'Content generation stopped due to safety settings. The prompt or response may have violated safety policies.'];
        } elseif (!isset($candidate['content']['parts'])) {
            error_log('AIG Gemini API Call Error: "parts" field missing in content. Finish Reason: ' . $finishReason . '. Full Response: ' . $response_body);
            return ['error' => 'Gemini API response structure malformed ("parts" field missing). Finish Reason: ' . $finishReason . '.'];
        } elseif (!is_array($candidate['content']['parts'])) {
            error_log('AIG Gemini API Call Error: "parts" field is not an array. Finish Reason: ' . $finishReason . '. Full Response: ' . $response_body);
            return ['error' => 'Gemini API response structure malformed ("parts" is not an array). Finish Reason: ' . $finishReason . '.'];
        } elseif (empty($candidate['content']['parts'])) {
            error_log('AIG Gemini API Call Error: "parts" array is empty. Finish Reason: ' . $finishReason . '. Full Response: ' . $response_body);
            return ['error' => 'Gemini API response structure malformed ("parts" array is empty). Finish Reason: ' . $finishReason . '.'];
        } elseif (!isset($candidate['content']['parts'][0]['text'])) {
            error_log('AIG Gemini API Call Error: "text" field missing in content parts[0]. Finish Reason: ' . $finishReason . '. Full Response: ' . $response_body);
            return ['error' => 'Gemini API response structure malformed ("text" field missing in parts). Finish Reason: ' . $finishReason . '.'];
        }
        
        // Fallback for other reasons or if text is just empty with a normal finish reason
        error_log('AIG Gemini API Call Error: No content in API response or unexpected structure (e.g. empty text). Finish Reason: ' . $finishReason . '. Full Response: ' . $response_body);
        return ['error' => 'No content in Gemini API response or unexpected structure. Finish Reason: ' . $finishReason . '.'];
    }
}
function aig_call_selected_api($prompt, $model, $max_tokens = 8192, $temperature = 0.7, $system_message_content = 'You are a helpful assistant.') {
    $aig_settings = get_option('aig_settings');
    $openai_api_key = $aig_settings['api_key'] ?? get_option('aig_api_key'); // Fallback for old key storage
    $gemini_api_key = $aig_settings['gemini_api_key'] ?? '';

    if (strpos($model, 'gemini') === 0) {
        // Call Gemini API
        if (empty($gemini_api_key)) {
            error_log('AIG Dispatch Error: Gemini model selected, but Gemini API key is empty.');
            return ['error' => 'Gemini API key not configured. Please set it in the plugin settings.'];
        }
        // Gemini API doesn't use a separate system message in the same way as OpenAI chat completions.
        // The prompt should be constructed to include any system-level instructions.
        return aig_call_gemini_api($prompt, $model, $gemini_api_key, $max_tokens, $temperature);
    } else {
        // Assume OpenAI or other future models handled by the original function
        if (empty($openai_api_key)) {
            error_log('AIG Dispatch Error: OpenAI model selected, but OpenAI API key is empty.');
            return ['error' => 'OpenAI API key not configured. Please set it in the plugin settings.'];
        }
        return aig_call_openai_api($prompt, $model, $openai_api_key, $max_tokens, $temperature, $system_message_content);
    }
}
function aig_call_openai_web_search_api(string $api_key, string $search_query) {
    if (empty($api_key)) {
        error_log('AIG Web Search API Call Error: API key is empty.');
        return false;
    }
    if (empty($search_query)) {
        error_log('AIG Web Search API Call Error: Search query is empty.');
        return false;
    }

    $endpoint = 'https://api.openai.com/v1/responses';

    $body = array(
        'model' => 'gpt-4.1', // As per instructions, though the endpoint is /responses, model is specified.
        'tools' => array(
            array('type' => 'web_search_preview')
        ),
        'input' => $search_query,
    );

    $request_args = array(
        'headers' => array(
            'Authorization' => 'Bearer ' . trim($api_key),
            'Content-Type' => 'application/json',
        ),
        'body' => wp_json_encode($body),
        'timeout' => 300,
    );

    error_log('AIG Web Search API Call Request to ' . $endpoint . ' with query "' . $search_query . '"');

    $response = wp_remote_post($endpoint, $request_args);

    if (is_wp_error($response)) {
        error_log('AIG Web Search API Call WP_Error: ' . $response->get_error_message());
        return false;
    }

    $response_code = wp_remote_retrieve_response_code($response);
    $response_body = wp_remote_retrieve_body($response);

    error_log('AIG Web Search API Call Response Code: ' . $response_code);
    // Avoid logging potentially very large response bodies by default, or truncate
    // error_log('AIG Web Search API Call Response Body: ' . substr($response_body, 0, 1000));


    if ($response_code !== 200) {
        error_log('AIG Web Search API Call Error: API request failed with status code ' . $response_code . '. Body: ' . $response_body);
        return false;
    }

    $result = json_decode($response_body, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log('AIG Web Search API Call Error: JSON decode error - ' . json_last_error_msg() . '. Body: ' . $response_body);
        return false;
    }
    
    // Assuming the response structure for web_search_preview might be nested or directly in 'choices' or similar.
    // For now, returning the full decoded result. The calling function will need to parse it.
    // Example: if (isset($result['choices'][0]['message']['tool_calls'][0]['function']['arguments']))
    // For 'v1/responses' with 'web_search_preview', the structure might be different.
    // Let's assume the relevant data is directly in the result or a sub-key.
    // The user prompt mentioned "assume for now it's a string or an array of search snippets that can be concatenated"
    // and "The exact structure of the v1/responses output with web_search_preview needs to be handled"
    // So, returning $result is appropriate for now.

    return $result;
}