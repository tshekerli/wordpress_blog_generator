<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Handles the AJAX request to refactor FAQ text.
 * Removes "Q " and "A " prefixes from each line.
 */
function aig_refactor_faq_handler() {
    // Check for nonce if you add one on the frontend for security
    // check_ajax_referer('aig_refactor_faq_nonce', 'nonce');

    $raw_faq_text = isset($_POST['faq_text']) ? stripslashes($_POST['faq_text']) : '';
    $model_from_post = isset($_POST['model']) ? sanitize_text_field($_POST['model']) : 'gpt-4o'; // Get model from JS

    if (empty(trim($raw_faq_text))) {
        wp_send_json_success(array('faq' => '')); // Return empty if input is empty
        return;
    }

    $prompt = "You are an expert text editor. Your task is to refactor the following FAQ text.
The goal is to extract ONLY the questions and their corresponding answers.
Remove any extraneous formatting, prefixes (like 'Q:', 'A:', 'Q ', 'A ', numbers, bullet points before questions), or conversational fluff.
Each question should be on its own line. Each answer should be on the line immediately following its question.
There should be a single blank line separating each question-answer pair from the next.
Do NOT include any text or explanation before the first question or after the last answer.
Maintain the original language of the FAQ content.

Original FAQ Text to Refactor:
---
{$raw_faq_text}
---

Refactored FAQ (ONLY questions and answers, formatted as specified):";

    $system_message = "You are an expert text editor specializing in reformatting FAQ content. Your SOLE task is to extract questions and answers from the provided text and reformat them into a clean list. Each question MUST be on its own line, followed by its answer on the NEXT line. Separate each Q&A pair with a SINGLE blank line. Remove ALL prefixes (like 'Q:', 'A:', numbers, bullets) and any other non-essential text. Preserve the original language and meaning. Output ONLY the questions and answers as per this structure.";

    // Max tokens might need adjustment based on typical FAQ length.
    $api_result = aig_call_selected_api($prompt, $model_from_post, 4096, 0.3, $system_message); // Lowered temperature for more deterministic output

    if (isset($api_result['error'])) {
        wp_send_json_error('Failed to refactor FAQ using AI: ' . $api_result['error']);
        return;
    }

    $refactored_faq_text = trim($api_result['content']);
    
    // Further clean-up to ensure only Q&A pairs with a blank line.
    // This regex aims to capture Q\nA pairs separated by one or more blank lines, then rejoins with one blank line.
    $lines = explode("\n", $refactored_faq_text);
    $cleaned_lines = [];
    $is_question_line = true; // Assume first non-empty line is a question

    foreach ($lines as $line) {
        $trimmed_line = trim($line);
        if (!empty($trimmed_line)) {
            $cleaned_lines[] = $trimmed_line;
        } else {
            // If we encounter a blank line and the previous line was an answer, this is a valid separator.
            // If previous was a question, or it's multiple blank lines, this logic might need refinement
            // For now, let's just ensure one blank line if the AI didn't provide it.
            if (!empty($cleaned_lines) && end($cleaned_lines) !== '') { // Add a blank line if previous wasn't blank
                 $cleaned_lines[] = '';
            }
        }
    }
    // Remove trailing blank lines
    while (end($cleaned_lines) === '') {
        array_pop($cleaned_lines);
    }
    // Ensure there's a blank line between Q&A pairs if AI missed it.
    // This is tricky without knowing if a line is Q or A. The prompt is key.
    // A simpler approach after AI: split by double newlines, filter empty, rejoin.
    $qa_pairs = preg_split('/\n\s*\n/', trim($refactored_faq_text), -1, PREG_SPLIT_NO_EMPTY);
    $final_text_parts = [];
    foreach ($qa_pairs as $pair_text) {
        $pair_lines = preg_split('/\n/', trim($pair_text), 2, PREG_SPLIT_NO_EMPTY); // Split into Q and A (max 2 parts)
        if (count($pair_lines) > 0) { // Ensure there's at least a question
            $final_text_parts[] = implode("\n", $pair_lines);
        }
    }
    $refactored_faq_text = implode("\n\n", $final_text_parts);


    wp_send_json_success(array('faq' => $refactored_faq_text));
}