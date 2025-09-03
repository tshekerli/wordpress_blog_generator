<?php
defined('ABSPATH') or die('No script kiddies please!');

function aig_generate_excerpt()
{
    $model = sanitize_text_field($_POST['model'] ?? 'gpt-4o');
    $data_json = stripslashes($_POST['data'] ?? '{}');
    $data = json_decode($data_json, true);
    $custom_prompt_template = sanitize_text_field($_POST['prompt'] ?? '');

    // Extract evaluation data if available
    $evaluation_data = $data['evaluation_data'] ?? null;
    $existing_content = isset($data['existing_content']) ? sanitize_text_field(stripslashes($data['existing_content'])) : '';

    $final_prompt = "";
    $title_for_prompt = $data['title'] ?? 'Untitled Article';
    $language_for_prompt = $data['language'] ?? 'English';
    $content_for_prompt = $data['content'] ?? 'No content provided.';
    // UI selected style/tone
    $ui_style = $data['style'] ?? 'Informative';
    $ui_tone = $data['tone'] ?? 'Neutral';


    if (!empty($custom_prompt_template)) {
        $placeholders = [
            '{TITLE}' => $title_for_prompt,
            '{LANGUAGE}' => $language_for_prompt,
            '{CONTENT}' => $content_for_prompt, // Full content for excerpt context
            '{STYLE}' => $ui_style,
            '{TONE}' => $ui_tone,
            '{TOPIC}' => $data['subject'] ?? ($evaluation_data['original_keyword'] ?? $title_for_prompt),
        ];
        if ($evaluation_data && is_array($evaluation_data)) {
            $placeholders['{INTENT}'] = $evaluation_data['intent'] ?? 'Not specified';
            $placeholders['{AUDIENCE}'] = $evaluation_data['audience'] ?? 'Not specified';
            $placeholders['{AUDIENCE_LEVEL}'] = $evaluation_data['audience_level'] ?? 'Not specified';
            $placeholders['{KEY_ASPECTS}'] = implode(', ', $evaluation_data['key_aspects'] ?? ['general topics']);
        }
        $placeholders['{EXISTING_CONTENT}'] = $existing_content;

        $final_prompt = str_replace(array_keys($placeholders), array_values($placeholders), $custom_prompt_template);
        $final_prompt .= "\n\nIMPORTANT: Write from a third-person perspective, as an external observer or journalist describing the subject. Avoid using first-person pronouns (e.g., 'we,' 'our,' 'my,' 'us,' 'I') when referring to the subject of the content.";

        if (!empty($existing_content) && strpos($custom_prompt_template, '{EXISTING_CONTENT}') === false) {
            $final_prompt .= "\n\nAn existing excerpt is: \"{$existing_content}\". Please generate a new, alternative version of this excerpt, ensuring it is still SEO-optimized, between 120-160 characters, and reflects the key article aspects and user intent differently or more effectively, following the main instructions.";
        }
        error_log("AIG Generate Excerpt - Using custom prompt template. Populated prompt (first 300 chars): " . substr($final_prompt, 0, 300));
    } else {
        // Default prompt construction
        $prompt_context = "Article Title: \"{$title_for_prompt}\"\n";
        $prompt_context .= "Language: {$language_for_prompt}\n";
        
        if ($evaluation_data && is_array($evaluation_data)) {
            $prompt_context .= "User Intent: " . ($evaluation_data['intent'] ?? 'General Information') . "\n";
            $prompt_context .= "Target Audience: " . ($evaluation_data['audience'] ?? 'General') . " (Level: " . ($evaluation_data['audience_level'] ?? 'Any') . ")\n";
            $prompt_context .= "Desired Tone for Excerpt: " . ($evaluation_data['tone'] ?? $ui_tone) . "\n"; // Prioritize eval tone
            if (!empty($evaluation_data['key_aspects'])) {
                $prompt_context .= "Key Article Aspects: " . implode(', ', $evaluation_data['key_aspects']) . "\n";
            }
        } else {
            $prompt_context .= "Desired Writing Style for Excerpt: {$ui_style}\n";
            $prompt_context .= "Desired Tone for Excerpt: {$ui_tone}\n";
        }
        // Provide a substantial part of the content for better excerpt generation
        $content_summary = mb_substr(strip_tags($content_for_prompt), 0, 1500); // Use mb_substr for multibyte
        if (strlen(strip_tags($content_for_prompt)) > 1500) {
            $content_summary .= "...";
        }
        $prompt_context .= "Full Article Content (summary for context):\n" . $content_summary . "\n\n";

        $final_prompt = "You are tasked with writing an SEO-optimized and engaging excerpt (meta description) for the article titled \"{$title_for_prompt}\" in {$language_for_prompt}.\n";
        
        if ($evaluation_data && is_array($evaluation_data)) {
            $final_prompt .= "\nIt is crucial that your output is strictly guided by the following keyword evaluation data:\n";
            $final_prompt .= "- User Intent: '" . ($evaluation_data['intent'] ?? 'General Information') . "'\n";
            $final_prompt .= "- Target Audience: '" . ($evaluation_data['audience'] ?? 'General') . "' (Level: '" . ($evaluation_data['audience_level'] ?? 'Any') . "')\n";
            $final_prompt .= "- Desired Tone for Excerpt: '" . ($evaluation_data['tone'] ?? $ui_tone) . "'\n"; // Prioritize eval tone
            if (!empty($evaluation_data['key_aspects'])) {
                $final_prompt .= "- Key Article Aspects to reflect: " . "'" . implode("', '", $evaluation_data['key_aspects']) . "'\n";
            }
        } else {
            $final_prompt .= "Desired Writing Style for Excerpt: {$ui_style}\n";
            $final_prompt .= "Desired Tone for Excerpt: {$ui_tone}\n";
        }
        $final_prompt .= "Article Content Summary for Context:\n" . $content_summary . "\n\n";

        $final_prompt .= "Instructions for Excerpt Generation:\n";
        $final_prompt .= "1. Strictly adhere to the provided keyword evaluation data (Intent, Audience, Tone, Key Aspects). The excerpt must reflect these elements.\n";
        $final_prompt .= "2. The excerpt must be between 120 and 160 characters.\n";
        $final_prompt .= "3. It should accurately summarize the article's core message (based on evaluation data) and entice users to click.\n";
        $final_prompt .= "4. Focus on the main keywords (derived from key aspects and topic) and user benefits (aligned with intent).\n";
        $final_prompt .= "5. IMPORTANT: Write from a third-person perspective, as an external observer or journalist describing the subject. Avoid using first-person pronouns (e.g., 'we,' 'our,' 'my,' 'us,' 'I') when referring to the subject of the content.\n";
        $final_prompt .= "6. Respond with ONLY the excerpt text. No additional words, remarks, or quotation marks around the excerpt.";

        if (!empty($existing_content)) {
            $final_prompt .= "\n\nAn existing excerpt is: \"{$existing_content}\". Please generate a new, alternative version of this excerpt, ensuring it is still SEO-optimized, between 120-160 characters, and reflects the key article aspects and user intent differently or more effectively.\n";
        }
        error_log("AIG Generate Excerpt - Using default prompt. Populated prompt (first 300 chars): " . substr($final_prompt, 0, 300));
    }

    $system_message_excerpt = "You are an expert SEO copywriter. Your primary goal is to create a meta description (excerpt) that strictly adheres to the provided keyword evaluation analysis (intent, audience, tone, key aspects) and other instructions, including any existing excerpt context for regeneration. Deviations from the evaluation data are not permitted. Respond with ONLY the excerpt text, ensuring it is between 120 and 160 characters.";
    // Max tokens for excerpt: 160 chars is roughly 40-80 tokens. Let's use 100 to be safe.
    $api_result = aig_call_selected_api($final_prompt, $model, 8192, 0.7, $system_message_excerpt);

    if (isset($api_result['error'])) {
        wp_send_json_error('Failed to generate excerpt: ' . $api_result['error']);
        return;
    }
    $excerpt = trim($api_result['content']);
    $excerpt = trim($excerpt, '"'); // Remove quotes if AI adds them
    wp_send_json_success(array('excerpt' => $excerpt));
}