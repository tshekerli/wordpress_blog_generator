<?php
defined('ABSPATH') or die('No script kiddies please!');

function aig_generate_content()
{
    error_log('New aig_generate_content (targeted web search) called.');
    $original_model_request = sanitize_text_field($_POST['model'] ?? 'gpt-4.1-2025-04-14');
    $data_json = stripslashes($_POST['data'] ?? '{}');
    $data = json_decode($data_json, true);

    error_log('Received data for targeted search generation: ' . $data_json);

    $title = sanitize_text_field($data['title'] ?? 'Untitled');
    $raw_sections_string = $data['sections'] ?? '';
    $language = sanitize_text_field($data['language'] ?? 'English');
    $style = sanitize_text_field($data['style'] ?? 'Descriptive');
    $tone = sanitize_text_field($data['tone'] ?? 'Neutral');
    $paragraph_count_per_section = intval($data['paragraph_count'] ?? 2);

    $evaluation_data = $data['evaluation_data'] ?? null;
    $ai_tone = $evaluation_data['tone'] ?? $tone;
    $ai_style = $evaluation_data['audience_level'] ?? $style;

    $existing_content_full = isset($data['existing_content']) ? wp_kses_post(stripslashes($data['existing_content'])) : '';

    $section_lines = explode("\n", $raw_sections_string);
    $section_names = [];
    foreach ($section_lines as $line) {
        $trimmed_line = trim($line);
        if (strpos($trimmed_line, '## ') === 0) {
            $section_names[] = trim(substr($trimmed_line, 3));
        } elseif (!empty($trimmed_line) && strpos($trimmed_line, '#') !== 0) {
            $section_names[] = $trimmed_line;
        } elseif (!empty($trimmed_line) && (strpos($trimmed_line, '# ') === 0 || strpos($trimmed_line, '### ') === 0)) {
            $section_names[] = trim(substr($trimmed_line, strpos($trimmed_line, ' ') + 1));
        }
    }
    $section_names = array_filter(array_map('trim', $section_names));

    if (empty($section_names)) {
        wp_send_json_error('No section names provided for content generation.');
        return;
    }
    error_log('Parsed section names for targeted search: ' . implode('; ', $section_names));

    $aig_settings = get_option('aig_settings');
    $openai_api_key = $aig_settings['api_key'] ?? get_option('aig_api_key');

    if (empty($openai_api_key)) {
        wp_send_json_error(['message' => 'OpenAI API key not configured. Cannot perform web search.']);
        return;
    }

    // --- PRE-SEARCH ANALYSIS STEP ---
    $targeted_search_queries = [];
    $pre_search_system_message = "You are an AI research assistant. Your task is to analyze an article's title and section names to identify which topics specifically require fresh web search data (e.g., for pricing, availability, contact details, or very recent news/developments not typically in static training data). For each identified topic, provide a concise, targeted search query in the specified language. Respond ONLY with a JSON object containing a key 'targeted_searches', which is an array of objects, each with 'topic_name' (string, can be a section name or a general topic) and 'search_query' (string, the specific query to run). If no specific topics require targeted search, return an empty array for 'targeted_searches'. Ensure search queries are optimized for finding factual, up-to-date information.";
    
    $pre_search_prompt_sections_list = "";
    foreach($section_names as $s_name) {
        $pre_search_prompt_sections_list .= "- " . $s_name . "\n";
    }

    $pre_search_user_prompt = "Article Title: \"{$title}\"\n\nSection Names:\n{$pre_search_prompt_sections_list}\nTarget Language for Search Queries: {$language}\n\nBased on the title and sections, identify topics that need fresh web data (especially for prices, availability, contact info, recent events, specifications). Provide a JSON response with a 'targeted_searches' key, containing an array of objects. Each object must have 'topic_name' and 'search_query'. If no specific searches are deemed necessary beyond a general search for the title, you can return an array with a single item for a general search, or an empty array if even that is not needed.\nExample JSON:\n{\n  \"targeted_searches\": [\n    {\"topic_name\": \"Price and Availability\", \"search_query\": \"current price of {$title} in {$language}\"},\n    {\"topic_name\": \"Latest User Reviews\", \"search_query\": \"latest user reviews for {$title} {$language}\"},\n    {\"topic_name\": \"Technical Specifications\", \"search_query\": \"detailed technical specifications {$title} {$language}\"}\n  ]\n}";

    error_log("Pre-search analysis prompt for {$title}: " . $pre_search_user_prompt);
    $pre_search_model = 'gpt-4.1-2025-04-14'; 
    $pre_search_api_result = aig_call_selected_api($pre_search_user_prompt, $pre_search_model, 1000, 0.3, $pre_search_system_message);

    if (isset($pre_search_api_result['error'])) {
        error_log('Pre-search analysis AI call failed: ' . $pre_search_api_result['error']);
    } else {
        $pre_search_response_content = trim($pre_search_api_result['content']);
        if (strpos($pre_search_response_content, '```json') === 0) {
            $pre_search_response_content = preg_replace('/^```json\s*/', '', $pre_search_response_content);
            $pre_search_response_content = preg_replace('/\s*```$/', '', $pre_search_response_content);
        }
        $decoded_pre_search = json_decode($pre_search_response_content, true);
        if (json_last_error() === JSON_ERROR_NONE && isset($decoded_pre_search['targeted_searches']) && is_array($decoded_pre_search['targeted_searches'])) {
            $targeted_search_queries = $decoded_pre_search['targeted_searches'];
            error_log('Pre-search analysis successful. Queries: ' . json_encode($targeted_search_queries));
        } else {
            error_log('Pre-search analysis AI response was not valid JSON or did not contain targeted_searches. JSON Error: ' . json_last_error_msg() . '. Response: ' . $pre_search_response_content);
        }
    }

    // --- WEB SEARCH EXECUTION STEP ---
    $web_search_summary_for_prompt = "";
    $all_individual_search_contents = [];

    if (!empty($targeted_search_queries)) {
        foreach ($targeted_search_queries as $search_item) {
            if (empty($search_item['search_query']) || empty($search_item['topic_name'])) {
                error_log('Skipping invalid targeted search item: ' . json_encode($search_item));
                continue;
            }
            $current_search_query = $search_item['search_query'];
            $current_topic_name = $search_item['topic_name'];
            error_log("Performing targeted web search for topic '{$current_topic_name}': {$current_search_query}");
            
            $single_web_search_result = aig_call_openai_web_search_api($openai_api_key, $current_search_query);

            if ($single_web_search_result === false || isset($single_web_search_result['error'])) {
                $error_detail = is_array($single_web_search_result) && isset($single_web_search_result['error']) ? $single_web_search_result['error'] : 'Unknown error';
                error_log("Targeted web search API call failed for topic '{$current_topic_name}', query '{$current_search_query}'. Error: " . $error_detail);
                continue; 
            }
            
            $extracted_single_search_content = "";
            if (is_array($single_web_search_result) && isset($single_web_search_result['output'])) {
                if (is_array($single_web_search_result['output'])) {
                    $temp_content_parts = [];
                    foreach ($single_web_search_result['output'] as $output_item) {
                        if (is_string($output_item)) {
                            $temp_content_parts[] = trim($output_item);
                        } elseif (is_array($output_item) || is_object($output_item)) {
                            $item_text = null;
                            if (is_array($output_item)) {
                                if (isset($output_item['content']) && is_array($output_item['content']) && !empty($output_item['content']) && isset($output_item['content'][0]['text']) && is_string($output_item['content'][0]['text'])) {
                                    $item_text = $output_item['content'][0]['text'];
                                } elseif (isset($output_item['snippet']) && is_string($output_item['snippet'])) $item_text = $output_item['snippet'];
                                elseif (isset($output_item['text']) && is_string($output_item['text'])) $item_text = $output_item['text'];
                                elseif (isset($output_item['content']) && is_string($output_item['content'])) $item_text = $output_item['content'];
                                elseif (isset($output_item['title']) && is_string($output_item['title'])) $item_text = $output_item['title'];
                            } else { 
                                if (isset($output_item->content) && is_array($output_item->content) && !empty($output_item->content) && isset($output_item->content[0]->text) && is_string($output_item->content[0]->text)) {
                                    $item_text = $output_item->content[0]->text;
                                } elseif (isset($output_item->snippet) && is_string($output_item->snippet)) $item_text = $output_item->snippet;
                                elseif (isset($output_item->text) && is_string($output_item->text)) $item_text = $output_item->text;
                                elseif (isset($output_item->content) && is_string($output_item->content)) $item_text = $output_item->content;
                                elseif (isset($output_item->title) && is_string($output_item->title)) $item_text = $output_item->title;
                            }
                            if (!is_null($item_text)) $temp_content_parts[] = trim($item_text);
                            else error_log("Web search output item for '{$current_topic_name}' is complex with no recognized text key: " . json_encode($output_item));
                        }
                    }
                    $extracted_single_search_content = implode("\n\n", array_filter($temp_content_parts));
                } elseif (is_string($single_web_search_result['output'])) {
                    $extracted_single_search_content = trim($single_web_search_result['output']);
                }
            } elseif (is_string($single_web_search_result)) {
                 $extracted_single_search_content = trim($single_web_search_result);
            }

            if (!empty(trim($extracted_single_search_content))) {
                $all_individual_search_contents[] = "Web search results for '{$current_topic_name}':\n\"\"\"\n" . trim($extracted_single_search_content) . "\n\"\"\"";
            }
        }
    } 
    
    if (empty($all_individual_search_contents)) { // If targeted searches yielded nothing, or if $targeted_search_queries was empty
        error_log('Targeted searches yielded no content or no queries were generated. Falling back to a general web search.');
        $fallback_search_query_parts = [];
        if (!empty($title)) $fallback_search_query_parts[] = $title;
        if ($evaluation_data && !empty($evaluation_data['key_aspects']) && is_array($evaluation_data['key_aspects'])) {
             $fallback_search_query_parts[] = "key aspects: " . implode(", ", array_slice($evaluation_data['key_aspects'],0,3));
        } elseif (!empty($section_names)) {
            $fallback_search_query_parts[] = "topics: " . implode(", ", array_slice($section_names, 0, 2));
        }
        $fallback_search_query_string = implode("; ", $fallback_search_query_parts);
        if (empty($fallback_search_query_string)) $fallback_search_query_string = $title ?: "general information";
        
        error_log('Constructed fallback web search query: ' . $fallback_search_query_string);
        $web_search_result_fallback = aig_call_openai_web_search_api($openai_api_key, $fallback_search_query_string);

        if ($web_search_result_fallback !== false && !isset($web_search_result_fallback['error'])) {
            $extracted_fallback_content = "";
             if (is_array($web_search_result_fallback) && isset($web_search_result_fallback['output'])) {
                if (is_array($web_search_result_fallback['output'])) {
                    $temp_fallback_parts = [];
                     foreach($web_search_result_fallback['output'] as $output_item_fallback) {
                        if(is_string($output_item_fallback)) $temp_fallback_parts[] = trim($output_item_fallback);
                        elseif(is_array($output_item_fallback) && isset($output_item_fallback['text']) && is_string($output_item_fallback['text'])) $temp_fallback_parts[] = trim($output_item_fallback['text']);
                        elseif(is_array($output_item_fallback) && isset($output_item_fallback['snippet']) && is_string($output_item_fallback['snippet'])) $temp_fallback_parts[] = trim($output_item_fallback['snippet']);
                     }
                     $extracted_fallback_content = implode("\n", $temp_fallback_parts);
                } elseif (is_string($web_search_result_fallback['output'])) {
                    $extracted_fallback_content = trim($web_search_result_fallback['output']);
                }
            }
            if(!empty(trim($extracted_fallback_content))) {
                 $all_individual_search_contents[] = "General web search results:\n\"\"\"\n" . trim($extracted_fallback_content) . "\n\"\"\"";
            }
        } else {
            $fallback_error_detail = is_array($web_search_result_fallback) && isset($web_search_result_fallback['error']) ? $web_search_result_fallback['error'] : 'Unknown error during fallback search';
            error_log('Fallback web search API call failed. Error: ' . $fallback_error_detail);
        }
    }
    
    if (!empty($all_individual_search_contents)) {
        $aggregated_search_content = implode("\n\n---\n\n", $all_individual_search_contents);
        $formatted_search_results = wp_strip_all_tags(trim($aggregated_search_content)); // Basic sanitization
        $max_search_summary_length = 4000; // Increased length for multiple search results
        if (strlen($formatted_search_results) > $max_search_summary_length) {
            $formatted_search_results = substr($formatted_search_results, 0, $max_search_summary_length) . "... (truncated)";
        }
        $web_search_summary_for_prompt = "Based on targeted web searches, here's some relevant information to consider:\n" . $formatted_search_results . "\n\n";
        error_log('Web search summary prepared for prompt. Aggregated Length: ' . strlen($web_search_summary_for_prompt));
    } else {
        error_log('All web search attempts (targeted and/or fallback) yielded no usable content.');
        wp_send_json_error(['message' => 'Web search completed but yielded no usable information.']);
        return;
    }

    // --- END WEB SEARCH STEP (Modified) ---

    $full_prompt = $web_search_summary_for_prompt; 
    $full_prompt .= "You are an expert content creator and SEO strategist. Your task is to generate a complete article based on the provided details. Strictly adhere to all instructions, including keyword evaluation data, writing principles, and output format.\n\n";
    $full_prompt .= "Article Title: \"{$title}\"\n";
    $full_prompt .= "Language: {$language}\n";
    $full_prompt .= "Desired Paragraphs per Section: {$paragraph_count_per_section}\n";

    if ($evaluation_data && is_array($evaluation_data)) {
        $full_prompt .= "\nCRITICAL: The entire article (introduction, all sections, table, conclusion) MUST strictly adhere to the following keyword evaluation data:\n";
        $full_prompt .= "- User Intent: '" . ($evaluation_data['intent'] ?? 'Not specified') . "'\n";
        $full_prompt .= "- Target Audience: '" . ($evaluation_data['audience'] ?? 'General') . "'\n";
        $full_prompt .= "- Audience Knowledge Level: '" . ($evaluation_data['audience_level'] ?? 'Beginner') . "' (This should influence the complexity and depth of explanations)\n";
        $full_prompt .= "- Overall Article Tone: '" . ($ai_tone) . "'\n";
        $full_prompt .= "- Overall Article Style: '" . ($ai_style) . "'\n";
        $full_prompt .= "- Key Aspects to be covered throughout the article: " . (!empty($evaluation_data['key_aspects']) ? "'" . implode("', '", $evaluation_data['key_aspects']) . "'" : 'Not specified') . "\n";
    } else {
        $full_prompt .= "Overall Article Tone: {$tone}\n";
        $full_prompt .= "Overall Article Style: {$style}\n";
    }

    if (!empty($existing_content_full)) {
        $full_prompt .= "\nIMPORTANT CONTEXT FOR REGENERATION: The following content already exists for this article. Your task is to regenerate the entire article, aiming for significant improvements, different perspectives, or additional relevant information. Do NOT simply repeat the existing content. Use it as a base for a substantially new version, ensuring all parts (intro, sections, table, outro) are fresh and improved.\nExisting Content Snippet (up to 2000 chars):\n---\n" . esc_html(substr($existing_content_full, 0, 2000)) . (strlen($existing_content_full) > 2000 ? '...' : '') . "\n---\n";
    }

    $full_prompt .= "\nARTICLE STRUCTURE AND CONTENT REQUIREMENTS:\n";
    $full_prompt .= "\n1. INTRODUCTION:\n";
    $full_prompt .= "   - Write a compelling introduction for the article (3-4 sentences max).\n";
    $full_prompt .= "   - Briefly introduce the topic and the general scope of what will be discussed, inspired by sections like: \"" . implode('", "', $section_names) . "\".\n";
    $full_prompt .= "   - IMPORTANT: Avoid self-referential phrases such as 'This guide covers...', 'In this article, we will explore...', 'Readers will find...', or any language that makes the introduction talk about itself. Instead, directly engage with the subject matter.\n";
    $full_prompt .= "   - Adhere to the third-person perspective unless 'Speak to the Reader' is highly appropriate for the target audience and intent.\n";

    $full_prompt .= "\n2. SECTION CONTENT (for each section listed below):\n";
    $full_prompt .= "   The article will have the following sections. For each section, provide content as specified:\n";
    foreach ($section_names as $s_name) {
        $full_prompt .= "   - Section Heading: \"{$s_name}\"\n";
    }
    $full_prompt .= "\n   Key Principles for Writing ALL Article Sections:\n";
    $full_prompt .= "   a. Strong Opening Sentence: Clearly state what the section is about.\n";
    $full_prompt .= "   b. One Main Idea Per Section: Focus each section on a single main idea related to its heading.\n";
    $full_prompt .= "   c. Paragraphs: Write exactly {$paragraph_count_per_section} paragraphs per section. For these paragraphs, vary their length: some should be 1 sentence, some 2 sentences, and some 3 sentences. Ensure all paragraphs are concise and clear, and do not exceed 3 sentences. Strive for a natural mix of these lengths across the paragraphs within each section, rather than making them all the same length.\n";
    $full_prompt .= "   d. Use Transitions: Ensure good flow between paragraphs and ideas.\n";
    $full_prompt .= "   e. Include Evidence/Examples/Data: Strengthen points where appropriate, drawing from the web search information provided if relevant to the section.\n";
    $full_prompt .= "   f. Speak to the Reader (When Appropriate): Use \"you\"/\"your\" if suitable for the audience and intent.\n";
    $full_prompt .= "   g. Mini-Summary/Call to Think: Each section should reinforce its key takeaway.\n";
    $full_prompt .= "   h. Adhere to the third-person perspective for the main narrative voice.\n";
    $full_prompt .= "   i. Use Markdown for formatting (e.g., bold, italics sparingly).\n";

    $full_prompt .= "\n3. HTML TABLE:\n";
    $full_prompt .= "   - Based on the entire article's content and any relevant web search data, generate a relevant and informative HTML table.\n";
    $full_prompt .= "   - The table should be a logical summary, comparison, or detailed breakdown relevant to the article.\n";
    $full_prompt .= "   - Use proper HTML: `<table>`, `<thead>`, `<tbody>`, `<tr>`, `<th>`, `<td>`. Ensure `<thead>` is used.\n";
    $full_prompt .= "   - Ensure data is accurate and adds value.\n";

    $full_prompt .= "\n4. CONCLUSION (OUTRO):\n";
    $full_prompt .= "   - Write a compelling conclusion (3-4 sentences max).\n";
    $full_prompt .= "   - Briefly summarize main points and restate the article's thesis or main argument impactfully.\n";
    $full_prompt .= "   - Offer a final insight, call to action (if intent-appropriate), or thought-provoking remark.\n";
    $full_prompt .= "   - Do not use phrases like 'In conclusion...' or 'To summarize...'.\n";
    $full_prompt .= "   - IMPORTANT: Avoid self-referential phrases such as 'As this guide has shown...', 'This article aimed to...', or any language that makes the conclusion talk about itself. Instead, provide a direct and impactful closing statement on the subject matter.\n";
    $full_prompt .= "   - Adhere to the third-person perspective.\n";

    $full_prompt .= "\n\nCRITICAL OUTPUT FORMATTING INSTRUCTIONS:\n";
    $full_prompt .= "You MUST structure your entire response using the following exact delimiters. Do NOT include any other text outside these delimited blocks:\n";
    $full_prompt .= "===INTRO===\n[Introduction content here]\n===END_INTRO===\n\n";
    foreach ($section_names as $s_name) {
        $full_prompt .= "===SECTION: {$s_name}===\n[Content for section \"{$s_name}\" here, {$paragraph_count_per_section} paragraphs]\n===END_SECTION: {$s_name}===\n\n";
    }
    $full_prompt .= "===TABLE===\n[Full HTML table code here]\n===END_TABLE===\n\n";
    $full_prompt .= "===OUTRO===\n[Conclusion content here]\n===END_OUTRO===\n";
    $full_prompt .= "\nEnsure all content (intro, sections, table text, outro) is in {$language} and strictly follows all provided guidelines, especially the keyword evaluation data and writing principles.\n";

    $system_message_full_article = "You are an expert content creator, SEO strategist, and data visualizer. Your task is to generate a complete, high-quality article including an introduction, content for multiple sections, an HTML table, and a conclusion, all in one continuous response. You MUST strictly adhere to all provided instructions: overall article parameters (title, language), keyword evaluation data (intent, audience, tone, key aspects), specific writing principles for each part, and the CRITICAL output formatting instructions using delimiters (===INTRO===, ===SECTION: ...===, ===TABLE===, ===OUTRO=== and their corresponding ===END_...=== tags). Deviations from any instruction, especially the output format, are not permitted.";
    
    error_log("Full prompt for main content generation (first 500 chars): " . substr($full_prompt, 0, 500));

    $content_generation_model = 'gpt-4.1-2025-04-14'; 
    error_log("Requesting content generation with model: " . $content_generation_model . ". Original request was for: " . $original_model_request);

    $api_result = aig_call_selected_api($full_prompt, $content_generation_model, 8192, 0.7, $system_message_full_article);

    if (isset($api_result['error'])) {
        wp_send_json_error('Failed to generate full article content: ' . $api_result['error']);
        return;
    }

    $raw_ai_response = $api_result['content'];
    error_log("Raw AI response for single call received. Length: " . strlen($raw_ai_response));

    $generated_parts = [];
    preg_match('/===INTRO===(.*?)===END_INTRO===/s', $raw_ai_response, $intro_matches);
    $generated_parts['intro'] = isset($intro_matches[1]) ? trim($intro_matches[1]) : "<!-- Introduction not found or parsing error -->";

    foreach ($section_names as $s_name) {
        $section_pattern = '/===SECTION: ' . preg_quote($s_name, '/') . '===(.*?)===END_SECTION: ' . preg_quote($s_name, '/') . '===/s';
        preg_match($section_pattern, $raw_ai_response, $section_matches);
        $generated_parts[$s_name] = isset($section_matches[1]) ? trim($section_matches[1]) : "<!-- Content for section '{$s_name}' not found or parsing error -->";
    }

    preg_match('/===TABLE===(.*?)===END_TABLE===/s', $raw_ai_response, $table_matches);
    $generated_parts['table'] = isset($table_matches[1]) ? trim($table_matches[1]) : "<!-- Table not found or parsing error -->";
    if (strpos(strtolower($generated_parts['table']), '<table') === false && !str_starts_with($generated_parts['table'], '<!--')) {
        $generated_parts['table'] = "<table>\n" . $generated_parts['table'] . "\n</table>";
    }

    preg_match('/===OUTRO===(.*?)===END_OUTRO===/s', $raw_ai_response, $outro_matches);
    $generated_parts['outro'] = isset($outro_matches[1]) ? trim($outro_matches[1]) : "<!-- Conclusion not found or parsing error -->";

    $final_content_parts = [];
    $final_content_parts[] = $generated_parts['intro'];

    $num_total_sections = count($section_names);
    $table_inserted = false;
    if ($num_total_sections > 0) {
        $table_insertion_point_index = floor(($num_total_sections * 2) / 3);
        if ($num_total_sections <= 3) $table_insertion_point_index = $num_total_sections -1;
        if ($table_insertion_point_index < 0) $table_insertion_point_index = 0;

        for ($i = 0; $i < $num_total_sections; $i++) {
            $current_section_name = $section_names[$i];
            $final_content_parts[] = "## " . $current_section_name;
            $final_content_parts[] = $generated_parts[$current_section_name] ?? "<!-- Content for {$current_section_name} not generated or parsing error -->";
            
            if (isset($generated_parts['table']) && !str_starts_with($generated_parts['table'], '<!--') && !$table_inserted && $i === $table_insertion_point_index) {
                $final_content_parts[] = $generated_parts['table'];
                $table_inserted = true;
                error_log("Table inserted after section: " . $current_section_name);
            }
        }
    }
    
    if (isset($generated_parts['table']) && !str_starts_with($generated_parts['table'], '<!--') && !$table_inserted) {
        $final_content_parts[] = $generated_parts['table'];
        $table_inserted = true; 
        error_log("Table appended at the end of content (or if no sections).");
    }

    $final_content_parts[] = $generated_parts['outro'];

    $final_content = implode("\n\n", array_filter($final_content_parts, function($part) {
        return is_string($part) && (trim($part) !== '' || str_starts_with($part, '<!--'));
    }));
    
    error_log("Final content assembled from single call. Total length: " . strlen($final_content));
    wp_send_json_success(array('content' => $final_content));
}