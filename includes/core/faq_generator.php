<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Process FAQ text, parse it into question-answer pairs, generate JSON-LD and HTML,
 * and append the FAQ HTML block to the content.
 *
 * @param string $content The original post content.
 * @param string $faq_text The raw FAQ text input.
 * @return array An array with updated content and FAQ JSON-LD data.
 */
function process_faq_and_append_content($content, $faq_text)
{
    error_log("Processing FAQ text:");
    error_log($faq_text);

    $faq_items = [];
    if (!empty($faq_text)) {
        $lines = array_filter(preg_split('/\r\n|\r|\n/', trim($faq_text)), function ($line) {
            return trim($line) !== '';
        });

        error_log("Number of lines after filtering: " . count($lines));

        $faq_items = [];
        // Remove all empty lines first
        $lines = array_filter($lines, function ($line) {
            return trim($line) !== '';
        });
        $lines = array_values($lines); // reindex array

        for ($i = 0; $i < count($lines); $i += 2) {
            $question = trim($lines[$i]);
            $answer = isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '';
            error_log("Pair index $i: Q='$question' A='$answer'");

            if ($question !== '') {
                $faq_items[] = ['question' => $question, 'answer' => $answer];
            }
        }
    }

    error_log("Total FAQ items parsed: " . count($faq_items));

    $faq_json_ld = [];
    foreach ($faq_items as $item) {
        $faq_json_ld[] = [
            '@type' => 'Question',
            'name' => $item['question'],
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text' => $item['answer'],
            ],
        ];
    }

    $faq_html = '';
    if (!empty($faq_items)) {
        $faq_html .= '<div style="height:20px;"></div>';
        $faq_html .= '<div class="faq-section">';
        $faq_html .= '<h1>Ən Çox Verilən Suallar</h1>';
        $index = 1;
        foreach ($faq_items as $item) {
            $question = isset($item['question']) ? esc_html($item['question']) : '';
            $answer = isset($item['answer']) ? esc_html($item['answer']) : '';
            if ($question !== '' && $answer !== '') {
                $faq_html .= '<div class="faq-item">';
                $faq_html .= '<strong class="faq-question" style="font-weight: 900; font-size: 1.1em;">' . $index . '. ' . $question . '</strong>';
                $faq_html .= '<p class="faq-answer" style="margin-top: -5px;" >' . $answer . '</p>';
                $faq_html .= '</div>';
                $index++;
            }
        }
        $faq_html .= '</div>';
    }


    return [$content, $faq_json_ld, $faq_html];
}


function aig_generate_faq()
{
    $model = sanitize_text_field($_POST['model'] ?? 'gpt-4.1-2025-04-14'); // Default model
    $data_json = stripslashes($_POST['data'] ?? '{}');
    $data = json_decode($data_json, true);
    $custom_prompt_template = sanitize_text_field($_POST['prompt'] ?? '');


    $evaluation_data = $data['evaluation_data'] ?? null;
    $existing_content = isset($data['existing_content']) ? sanitize_textarea_field(stripslashes($data['existing_content'])) : '';

    $final_prompt_for_faq = "";

    // Prepare base data for placeholders
    $title_for_prompt = $data['title'] ?? 'Untitled Article';
    $content_for_prompt = $data['content'] ?? 'No content provided.'; // Full content is good for FAQ
    $sections_for_prompt = $data['sections'] ?? 'General sections.';
    $excerpt_for_prompt = $data['excerpt'] ?? 'No excerpt.';
    $language_for_prompt = $data['language'] ?? 'English';
    $ui_style = $data['style'] ?? 'Informative'; // Style from UI
    $ui_tone = $data['tone'] ?? 'Neutral';       // Tone from UI
    $original_keyword_for_prompt = $data['subject'] ?? ($evaluation_data['original_keyword'] ?? $title_for_prompt);


    if (!empty($custom_prompt_template)) {
        $placeholders = [
            '{TITLE}' => $title_for_prompt,
            '{CONTENT}' => $content_for_prompt,
            '{SECTIONS}' => $sections_for_prompt,
            '{EXCERPT}' => $excerpt_for_prompt,
            '{LANGUAGE}' => $language_for_prompt,
            '{WRITING_STYLE}' => $ui_style,
            '{WRITING_TONE}' => $ui_tone,
            '{TOPIC}' => $original_keyword_for_prompt,
        ];
        if (isset($evaluation_data) && is_array($evaluation_data)) { // Added isset()
            $placeholders['{INTENT}'] = $evaluation_data['intent'] ?? 'Not specified';
            $placeholders['{AUDIENCE}'] = $evaluation_data['audience'] ?? 'Not specified';
            $placeholders['{AUDIENCE_LEVEL}'] = $evaluation_data['audience_level'] ?? 'Not specified';
            $placeholders['{KEY_ASPECTS}'] = isset($evaluation_data['key_aspects']) && is_array($evaluation_data['key_aspects']) ? implode(', ', $evaluation_data['key_aspects']) : 'general topics';
        }
        $placeholders['{EXISTING_CONTENT}'] = $existing_content;

        $final_prompt_for_faq = str_replace(array_keys($placeholders), array_values($placeholders), $custom_prompt_template);
        $final_prompt_for_faq .= "\n\nIMPORTANT: Write all FAQs from a third-person perspective, as an external observer or journalist describing the subject ({TOPIC}). Avoid using first-person pronouns (e.g., 'we,' 'our,' 'my,' 'us,' 'I') when referring to the subject of the content. For example, instead of 'Our menu includes...', phrase it as 'The menu at {TOPIC} includes...' or '{TOPIC}'s menu features...'.";

        if (!empty($existing_content) && strpos($custom_prompt_template, '{EXISTING_CONTENT}') === false) {
            $final_prompt_for_faq .= "\n\nThe following FAQs already exist:\n{$existing_content}\n\nPlease generate 8-12 new, distinct FAQ questions and answers that are not covered in the existing set but are still relevant to the article content and keyword evaluation data, following the main instructions. Aim to provide additional value or cover different common questions.\n";
        }
        error_log("AIG Generate FAQ - Using custom prompt template. Populated prompt (first 300 chars): " . substr($final_prompt_for_faq, 0, 300));
    } else {
        // Default prompt construction
        $prompt_context = "Article Title: \"{$title_for_prompt}\"\n";
        $prompt_context .= "Language: {$language_for_prompt}\n";
        $prompt_context .= "Primary Keyword/Topic: {$original_keyword_for_prompt}\n";

        if (isset($evaluation_data) && is_array($evaluation_data)) { // Added isset()
            $prompt_context .= "User Intent: " . ($evaluation_data['intent'] ?? 'General Information') . "\n";
            $prompt_context .= "Target Audience: " . ($evaluation_data['audience'] ?? 'General') . " (Level: " . ($evaluation_data['audience_level'] ?? 'Any') . ")\n";
            $prompt_context .= "Overall Tone: " . ($evaluation_data['tone'] ?? $ui_tone) . "\n";
            if (isset($evaluation_data['key_aspects']) && is_array($evaluation_data['key_aspects']) && !empty($evaluation_data['key_aspects'])) { // Added isset() and is_array()
                $prompt_context .= "Key Article Aspects: " . implode(', ', $evaluation_data['key_aspects']) . "\n";
            }
        } else {
            $prompt_context .= "Writing Style: {$ui_style}\n";
            $prompt_context .= "Overall Tone: {$ui_tone}\n";
        }

        // Provide a substantial summary of the content for FAQ generation
        $content_summary_for_faq = mb_substr(strip_tags($content_for_prompt), 0, 2000); // Increased summary length
        if (mb_strlen(strip_tags($content_for_prompt)) > 2000) {
            $content_summary_for_faq .= "...";
        }
        $prompt_context .= "Article Content Summary:\n" . $content_summary_for_faq . "\n\n";
        if (!empty($sections_for_prompt)) {
            $prompt_context .= "Article Sections:\n" . strip_tags($sections_for_prompt) . "\n\n";
        }

        $final_prompt_for_faq = "You are tasked with generating 8-12 relevant FAQ questions and their answers for a blog post in {$language_for_prompt}.\n";
        $final_prompt_for_faq .= "The article details are as follows:\n";
        $final_prompt_for_faq .= "- Title: \"{$title_for_prompt}\"\n";
        $final_prompt_for_faq .= "- Primary Keyword/Topic: {$original_keyword_for_prompt}\n";

        if (isset($evaluation_data) && is_array($evaluation_data)) {
            $final_prompt_for_faq .= "\nIt is crucial that the FAQs are strictly based on and align with the following keyword evaluation data:\n";
            $final_prompt_for_faq .= "- User Intent: '" . ($evaluation_data['intent'] ?? 'General Information') . "'\n";
            $final_prompt_for_faq .= "- Target Audience: '" . ($evaluation_data['audience'] ?? 'General') . "' (Level: '" . ($evaluation_data['audience_level'] ?? 'Any') . "')\n";
            $final_prompt_for_faq .= "- Overall Tone: '" . ($evaluation_data['tone'] ?? $ui_tone) . "'\n";
            if (isset($evaluation_data['key_aspects']) && is_array($evaluation_data['key_aspects']) && !empty($evaluation_data['key_aspects'])) {
                $final_prompt_for_faq .= "- Key Article Aspects to focus on for FAQ relevance: " . "'" . implode("', '", $evaluation_data['key_aspects']) . "'\n";
            }
        } else {
            $final_prompt_for_faq .= "Writing Style: {$ui_style}\n";
            $final_prompt_for_faq .= "Overall Tone: {$ui_tone}\n";
        }

        $final_prompt_for_faq .= "Article Content Summary for Context:\n" . $content_summary_for_faq . "\n";
        if (!empty($sections_for_prompt)) {
            $final_prompt_for_faq .= "Article Sections Summary for Context:\n" . strip_tags($sections_for_prompt) . "\n\n";
        }

        $final_prompt_for_faq .= "Instructions for FAQ Generation:\n";
        $final_prompt_for_faq .= "1. Strictly base the FAQ questions and answers on the provided article context and, most importantly, the keyword evaluation data (Intent, Audience, Key Aspects).\n";
        $final_prompt_for_faq .= "2. Each question should be on its own line.\n";
        $final_prompt_for_faq .= "3. Each answer should immediately follow its question on the next line.\n";
        $final_prompt_for_faq .= "4. Do not use any numbering (e.g., 1., 1.1, a.) or prefixes for the questions or answers (like 'Q:' or 'A:').\n";
        $final_prompt_for_faq .= "5. Ensure questions are natural, relevant to the key aspects, and what a reader aligned with the target audience and intent might genuinely ask.\n";
        $final_prompt_for_faq .= "6. Answers should be concise and directly address the question, drawing information from the article context and aligning with the evaluation data.\n";
        $final_prompt_for_faq .= "7. IMPORTANT: Write all FAQs from a third-person perspective, as an external observer or journalist describing the subject ('{$original_keyword_for_prompt}'). Avoid using first-person pronouns (e.g., 'we,' 'our,' 'my,' 'us,' 'I') when referring to the subject of the content. For example, instead of 'Our menu includes...', phrase it as 'The menu at {$original_keyword_for_prompt} includes...' or '{$original_keyword_for_prompt}\\'s menu features...'.\n";
        $final_prompt_for_faq .= "8. Respond ONLY with the questions and answers as plain text. Do not use any markdown formatting (e.g., bold (`**text**`), italics).\n";
        $final_prompt_for_faq .= "9. After each answer, include a single empty line before the next question (i.e., Question\\nAnswer\\n\\nQuestion\\nAnswer).\n";
        $final_prompt_for_faq .= "10. Respond ONLY with the questions and answers formatted as specified. No additional remarks or explanations.";

        if (!empty($existing_content)) {
            $final_prompt_for_faq .= "\n\nThe following FAQs already exist:\n{$existing_content}\n\nPlease generate 8-12 new, distinct FAQ questions and answers that are not covered in the existing set but are still relevant to the article content and keyword evaluation data. Aim to provide additional value or cover different common questions.\n";
        }
        error_log("AIG Generate FAQ - Using default prompt. Populated prompt (first 300 chars): " . substr($final_prompt_for_faq, 0, 300));
    }

    $system_message_faq = "You are an expert content assistant. Your primary goal is to generate relevant and concise FAQs for a blog post that strictly adhere to the provided keyword evaluation analysis (intent, audience, key aspects) and article context, including any existing FAQ context for regeneration. Deviations from the evaluation data are not permitted. Follow formatting instructions precisely.";
    $api_result = aig_call_selected_api($final_prompt_for_faq, $model, 8192, 0.7, $system_message_faq);

    if (isset($api_result['error'])) {
        wp_send_json_error('Failed to generate FAQ: ' . $api_result['error']);
        return;
    }
    $faq = trim($api_result['content']);
    wp_send_json_success(array('faq' => $faq));
}