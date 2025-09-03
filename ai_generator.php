<?php
// Includes necessary files and sets up plugin information.
require_once plugin_dir_path(__FILE__) . 'settings.php';
require_once plugin_dir_path(__FILE__) . 'includes/core/faq_generator.php';
require_once plugin_dir_path(__FILE__) . 'includes/core/api-functions.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-evaluate-keyword.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-generate-title.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-generate-sections.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-generate-content.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-generate-excerpt.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-generate-tags.php';
require_once plugin_dir_path(__FILE__) . 'includes/handlers/handler-refactor-faq.php';

/*
Plugin Name: AI Auto Publisher for AzStudy.az 
Plugin URI: https://your-site.com/ai-auto-publisher
Description: Custom AI blog generator using OpenAI.
Version: 1.7
Author: Azstudy
*/

defined('ABSPATH') or die('No script kiddies please!');

// Enqueues admin-specific CSS and JavaScript files.
add_action('admin_enqueue_scripts', 'aig_admin_enqueue_assets');
function aig_admin_enqueue_assets($hook)
{
    if ($hook === 'toplevel_page_ai-generator' || $hook === 'ai-generator_page_ai-generator-settings') {
        wp_enqueue_style('aig-admin-style', plugin_dir_url(__FILE__) . 'assets/css/style.css');
        wp_enqueue_script('aig-generate-all-button', plugin_dir_url(__FILE__) . 'includes/core/generate_all_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-sections-button', plugin_dir_url(__FILE__) . 'includes/core/generate_sections_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-content-button', plugin_dir_url(__FILE__) . 'includes/core/generate_content_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-excerpt-button', plugin_dir_url(__FILE__) . 'includes/core/generate_excerpt_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-tags-button', plugin_dir_url(__FILE__) . 'includes/core/generate_tags_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-title-button', plugin_dir_url(__FILE__) . 'includes/core/generate_title_button.js', array('jquery'), null, true);
        wp_enqueue_script('aig-generate-faq-button', plugin_dir_url(__FILE__) . 'includes/core/generate_faq_button.js', array('jquery'), null, true); // Enqueue new FAQ script
        wp_enqueue_script('aig-admin-main-scripts', plugin_dir_url(__FILE__) . 'includes/core/aig-admin-main.js', array('jquery'), null, true);
    }
}


add_action('wp_ajax_aig_evaluate_keyword', 'aig_evaluate_keyword_handler'); // Handles AJAX request for keyword evaluation.
add_action('wp_ajax_aig_generate_title', 'aig_generate_title'); // Handles AJAX request for title generation.
add_action('wp_ajax_aig_generate_sections', 'aig_generate_sections'); // Handles AJAX request for section generation.
add_action('wp_ajax_aig_generate_content', 'aig_generate_content'); // Handles AJAX request for content generation.
add_action('wp_ajax_aig_generate_excerpt', 'aig_generate_excerpt'); // Handles AJAX request for excerpt generation.
add_action('wp_ajax_aig_generate_tags', 'aig_generate_tags'); // Handles AJAX request for tag generation.
add_action('wp_ajax_aig_generate_faq', 'aig_generate_faq'); // Handles AJAX request for FAQ generation.
add_action('wp_ajax_aig_refactor_faq', 'aig_refactor_faq_handler'); // Handles AJAX request for FAQ refactoring.
add_action('wp_ajax_aig_create_post', 'aig_create_post'); // Handles AJAX request to create a new post.

// Handles the AJAX request to create a new WordPress post with AI-generated content.
function aig_create_post()
{
    require_once plugin_dir_path(__FILE__) . 'includes/core/faq_generator.php';

    $title = sanitize_text_field($_POST['title'] ?? '');
    $content = wp_kses_post($_POST['content'] ?? '');
    $content = preg_replace('/^##\s*(.+)$/m', '<h2>$1</h2>', $content);
    $excerpt = sanitize_text_field($_POST['excerpt'] ?? '');
    $tags = sanitize_text_field($_POST['tags'] ?? '');
    $faq_text = $_POST['faq'] ?? '';

    // Use the new function to process FAQ and get updated content and JSON-LD
    list($content, $faq_json_ld, $faq_html) = process_faq_and_append_content($content, $faq_text);
    // Append FAQ HTML explicitly at the bottom of content
    $content .= $faq_html;

    if (empty($title) || empty($content)) {
        wp_send_json_error('Title and content are required');
    }

    $post_data = array(
        'post_title' => $title,
        'post_content' => $content,
        'post_excerpt' => $excerpt,
        'post_status' => 'draft',
        'post_type' => 'post',
        'post_author' => get_current_user_id()
    );

    $post_id = wp_insert_post($post_data, true);

    error_log('Post created with ID: ' . $post_id);

    if (is_wp_error($post_id)) {
        wp_send_json_error($post_id->get_error_message());
    }

    if (!empty($tags)) {
        $tag_array = array_map('trim', explode(',', $tags));
        wp_set_post_tags($post_id, $tag_array);
    }

    // Update FAQ JSON-LD post meta with correct post ID
    if (!empty($faq_json_ld) && !is_wp_error($post_id)) {
        update_post_meta($post_id, '_aig_faq_json_ld', $faq_json_ld);
    }

    wp_send_json_success(array(
        'post_id' => $post_id,
        'edit_url' => get_edit_post_link($post_id, 'url')
    ));
}


// Adds the main plugin menu and submenu pages to the WordPress admin.
add_action('admin_menu', 'ai_generator_admin_menu');

// Renders the plugin's settings page.
function ai_generator_settings_page()
{
    static $settings_page = null;
    if ($settings_page === null) {
        require_once plugin_dir_path(__FILE__) . 'settings.php';
        $settings_page = new AIG_Settings_Page();
    }
    $settings_page->create_admin_page();
}


// Sets up the admin menu pages for the AI Generator plugin.
function ai_generator_admin_menu()
{
    add_menu_page(
        'AI Content Generator',
        'AI Generator',
        'read', 
        'ai-generator',
        'ai_generator_admin_page',
        'dashicons-edit'
    );

    add_submenu_page(
        'ai-generator',
        'AI Generator Settings',
        'Settings',
        'read', 
        'ai-generator-settings',
        'ai_generator_settings_page'
    );
}

// Renders the main admin page for the AI Content Generator.
function ai_generator_admin_page()
{
    $aig_settings = get_option('aig_settings');
    $gemini_api_key_present = !empty($aig_settings['gemini_api_key']);

    if (empty(get_option('aig_api_key'))) {
        echo '<div class="error"><p>Please configure your API key in Settings first.</p></div>';
        return;
    }

    ?>
    <style>
        .ai-buddy-wrapper {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .ai-buddy-header {
            margin-bottom: 20px;
        }

        .ai-buddy-main-container {
            display: flex;
            gap: 20px;
            align-items: flex-start;
        }

        .ai-buddy-container-content {
            flex: 2;
            background: #fff;
            padding: 20px;
            border-radius: 4px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            min-width: 0;
        }




        .section {
            margin-bottom: 25px;
        }

        .section-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 1px solid #eee;
        }

        .section-content {
            padding: 0 10px;
        }

        .section-field {
            margin-bottom: 15px;
        }

        .section-field textarea,
        .section-field input[type="text"] {
            width: 100%;
            min-width: 350px;
            max-width: 700px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 3px;
            box-sizing: border-box;
        }

        .ai-buddy-button {
            background: #2271b1;
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 3px;
            cursor: pointer;
            min-width: 80px;
            text-align: center;
        }

        .ai-buddy-button:hover {
            background: #135e96;
        }

        .running-generation {
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 3px;
        }

        .progress-bar-box {
            height: 4px;
            background: #e9ecef;
            margin: 10px 0;
            border-radius: 2px;
            overflow: hidden;
        }

        .progress-bar {
            display: block;
            height: 100%;
            background: #2271b1;
            transition: width 0.3s;
        }
    </style>
    <div class="wrap">
        <div class="ai-buddy-wrapper">

            <div class="ai-buddy-header">
                <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            </div>


            <div class="ai-buddy-main-container">
                <div class="ai-buddy-container-content">

                    <div class="section" id="post-message-box">
                        <div class="section-title">Subject</div>
                        <div class="section-content">
                            <div class="section-field">
                                <textarea name="topic-message" placeholder="Please provide the subject of your post"
                                    id="topic-message"></textarea>
                            </div>
                            <div class="drop-down-box-wrapper">
                                <div class="section-buttons-box">
                                    <button type="submit" id="aig-generate-all-btn"
                                        class="ai-buddy-button aig-button-generate-all" disabled="">Generate all</button>
                                    <button class="ai-buddy-button outline aig-button-try-sample"
                                        data-sample="Helpful tips">Try
                                        sample</button>
                                    <button type="reset"
                                        class="ai-buddy-button right-alignment aig-button-reset">Reset</button>
                                </div>
                            </div>
                            <div class="running-generation" style="display: none;">
                                <div class="running-generation-loader">
                                    <div class="running-generation-sub-title">
                                        Generating post...
                                        <span class="running-generation-count">00:00</span>
                                    </div>
                                    <div class="progress-bar-box"><span class="progress-bar" role="progressbar"
                                            style="width: 0;"></span></div>
                                </div>
                                <button class="ai-buddy-button outline button-abort">Cancel</button>
                            </div>
                        </div>
                    </div>
                    <div class="section" id="post-section-box">
                        <div class="section-title">Sections</div>
                        <div class="section-content">
                            <div class="drop-down-box-wrapper"
                                style="display: flex; flex-direction: column; align-items: flex-start; gap: 5px">
                                <div class="section-subtitle"><span>The number of sections that are being generated</span>
                                </div>
                                <div class="drop-down-box" style="display: flex; gap: 10px; flex-direction: column;">
                                    <div class="drop-down-column">
                                        <select id="count-post-section" class="ai-buddy-select select2-hidden-accessible"
                                            title="count-post-section" data-select2-id="select2-data-count-post-section"
                                            tabindex="-1" aria-hidden="true">
                                            <option value="8" data-select2-id="select2-data-2-1zzi" >8</option>
                                            <option value="6" data-select2-id=>6</option>
                                            <option value="7">7</option>
                                            
                                            <option value="9">9</option>
                                            <option value="10" >10</option>
                                            <option value="11">11</option>
                                            <option value="12">12</option>
                                            
                                            <option value="13" >13</option>
                                            <option value="14">14</option>
                                            <option value="15">15</option>
                                            <option value="16">16</option>
                                            <option value="18">18</option>
                                            <option value="20">20</option>
                                        </select>
                                    </div>
                                    <div class="drop-down-button">
                                        <button type="button"
                                            class="ai-buddy-button dependent-fields aig-button-generate-sections"
                                            disabled="">Generate sections</button>
                                    </div>
                                </div>
                            </div>
                            <div class="running-generation" style="display: none;">
                                <div class="running-generation-loader">
                                    <div class="running-generation-sub-title">
                                        Generating sections...
                                        <span class="running-generation-count">00:00</span>
                                    </div>
                                    <div class="progress-bar-box"><span class="progress-bar" role="progressbar"
                                            style="width: 0;"></span></div>
                                </div>
                                <button class="ai-buddy-button outline button-abort">Cancel</button>
                            </div>
                            <div class="section-field">
                                <label class="section-subtitle">
                                    <span></span>
                                    <textarea placeholder="Please provide Sections for your post" id="post-section"
                                        class="dependent-fields"
                                        style="color: #000; min-height: 100px;"></textarea>
                                </label>
                            </div>
                            <div class="section-field-information">
                                <span class="aibuddy-information"></span> Yazıda İstədiyiniz dəyişiklikləri edə bilərsiniz
                            </div>
                        </div>
                    </div>
                    <div class="section" id="post-title-box">
                        <div class="section-title">Title</div>
                        <div class="section-content">
                            <button type="button" id="aig-generate-title-btn" class="ai-buddy-button aig-button-generate-title" disabled>Generate title</button>
                            <div class="section-field" style="display: flex; align-items: center; gap: 10px;">
                                <input type="text" id="post-title" name="post-title" value=""
                                    placeholder="Please provide the title of your post" style="flex-grow: 1;">
                                
                            </div>
                        </div>
                    </div>
                    <div class="section" id="post-content-box">
                        <div class="section-title">Content</div>
                        <div class="section-content">
                            <div class="drop-down-box-wrapper"
                                style="display: flex; flex-direction: column; align-items: flex-start; gap: 5px"">
                            <div class=" section-subtitle"><span>Number of paragraphs in each section</span></div>
                            <div class="drop-down-box">
                                <div class="drop-down-column">
                                    <select id="count-post-content" class="ai-buddy-select select2-hidden-accessible"
                                        title="count-post-content" data-select2-id="select2-data-count-post-content"
                                        tabindex="-1" aria-hidden="true">
                                        <option value="1" data-select2-id="select2-data-4-c0r0" >1</option>
                                        
                                        <option value="2" >2</option>
                                        
                                        
                                        <option value="3">3</option>
                                        <option value="4">4</option>
                                        <option value="6">6</option>
                                    </select>
                                </div>
                                <div class="drop-down-button">
                                    <button type="button"
                                        class="ai-buddy-button dependent-fields aig-button-generate-content"
                                        disabled="">Generate content</button>
                                    
                                </div>
                            </div>
                        </div>
                        <div class="running-generation" style="display: none;">
                            <div class="running-generation-loader">
                                <div class="running-generation-sub-title">
                                    Generating post...
                                    <span class="running-generation-count">00:28</span>
                                </div>
                                <div class="progress-bar-box"><span class="progress-bar" role="progressbar"
                                        style="width: 0;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></span>
                                </div>
                            </div>
                            <button class="ai-buddy-button outline button-abort">Cancel</button>
                        </div>
                        <div class="section-field">
                            <label class="section-subtitle">
                                <span></span>
                                <textarea placeholder="Please input the content of the post" id="post-content"
                                    class="high-altitude dependent-fields" disabled=""></textarea>
                            </label>
                        </div>
                        <div class="section-field-information">
                            <div class="section-field-information">
                                <span class="aibuddy-information"></span> Post yaratmadan əvvəl dəyişiklik edə bilərsiniz
                            </div>
                        </div>
                    </div>
                    <div class="section" id="post-excerpt-box" style="margin-top: 10px;">
                        <div class="section-title">Excerpt</div>
                        <div class="section-content">
                            <div class="section-field">
                                <textarea placeholder="Please provide the Excerpt of your post" id="post-excerpt"
                                    class="dependent-fields" disabled=""></textarea>
                                <div class="drop-down-box-wrapper"
                                    style="display: flex; flex-direction: column; align-items: flex-start; gap: 5px">
                                    <div class="section-button-box">
                                        <button type="button"
                                            class="ai-buddy-button dependent-fields aig-button-generate-excerpt"
                                            disabled="">Generate Excerpt</button>
                                        
                                        

                                    </div>
                                </div>
                                <div class="running-generation" style="display: none;">
                                    <div class="running-generation-loader">
                                        <div class="running-generation-sub-title">
                                            Generating excerpt...
                                            <span class="running-generation-count">00:00</span>
                                        </div>
                                        <div class="progress-bar-box"><span class="progress-bar" role="progressbar"
                                                style="width: 0%;"></span></div>
                                    </div>
                                    <button class="ai-buddy-button outline button-abort">Cancel</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="section-content content-params">
                <div class="ai-buddy-accordion">
                    <div class="section ai-buddy-accordion-section">
                        <div class="section-title active">Model Options</div>
                        <div class="section-content content-params">
                            <div class="section-subtitle"><span>AI Model:</span></div>
                            <select name="ai-buddy-ai-model" id="language-model-select"
                                class="ai-buddy-select select2-hidden-accessible"
                                data-select2-id="select2-data-language-model-select" tabindex="-1" aria-hidden="true">
                                <optgroup label="OpenAI">
                                    <option value="gpt-4.1-2025-04-14" selected="" data-select2-id="select2-data-12-9egg">GPT 4.1
                                    </option>
                                    <option value="o4-mini-2025-04-16">o4-mini</option>
                                    <option value="">o3</option>
                                    <option value="gpt-4o"  >GPT 4o
                                    </option>
                                    
                                    <option value="gpt-4-turbo">GPT 4 Turbo</option>
                                    
                                    <option value="gpt-4">GPT 4</option>
                                    <option value="gpt-3.5-turbo-16k">GPT 3.5 Turbo 16k</option>
                                    <option value="gpt-3.5-turbo">GPT 3.5 Turbo</option>
                                    <option value="gpt-3.5-turbo-instruct">GPT 3.5 Turbo Instruct</option>
                                </optgroup>
                                <optgroup label="Google">
                                    <option value="gemini-2.5-flash-preview-05-20" <?php echo !$gemini_api_key_present ? 'disabled=""' : ''; ?>>Gemini 2.5 Flash Preview<?php echo !$gemini_api_key_present ? ' (API Key not entered)' : ''; ?></option>
                                    <option value="gemini-2.0-flash" <?php echo !$gemini_api_key_present ? 'disabled=""' : ''; ?>>Gemini 2.0 Flash<?php echo !$gemini_api_key_present ? ' (API Key not entered)' : ''; ?></option>
                                    <option value="gemini-1.5-flash" <?php echo !$gemini_api_key_present ? 'disabled=""' : ''; ?>>Gemini 1.5 Flash<?php echo !$gemini_api_key_present ? ' (API Key not entered)' : ''; ?></option>
                                    <option value="gemini-1.5-pro" <?php echo !$gemini_api_key_present ? 'disabled=""' : ''; ?>>Gemini 1.5 Pro<?php echo !$gemini_api_key_present ? ' (API Key not entered)' : ''; ?></option>
                                </optgroup>
                                <optgroup label="Claude">
                                    <option value="claude-3-7-sonnet-latest" disabled="">Claude 3.7 Sonnet (API Key
                                        not entered)</option>
                                    <option value="claude-3-5-sonnet-latest" disabled="">Claude 3.5 Sonnet v2 (API
                                        Key not entered)</option>
                                    <option value="claude-3-5-haiku-latest" disabled="">Claude 3.5 Haiku (API Key
                                        not entered)</option>
                                    <option value="claude-3-5-sonnet-20240620" disabled="">Claude 3.5 Sonnet (API
                                        Key not entered)</option>
                                </optgroup>
                            </select>
                            <div style="margin-top: 10px;">
                                <button type="button" class="ai-buddy-button" id="prompts-button">Prompts</button>
                            </div>

                            <div class="section ai-buddy-accordion-section" id="sidebari"
                                style="display: flex; flex-direction: column; gap: 10px; margin-top:10px ">
                                <div class="section-subtitle"><span>Language of the text:</span></div>
                                <select id="select-language" class="ai-buddy-select select2-hidden-accessible"
                                    data-select2-id="select2-data-select-language" tabindex="-1" aria-hidden="true">
                                    <option value="Arabic">Arabic</option>
                                    <option value="Azeri">Azeri</option>
                                    <option value="Bulgarian">Bulgarian</option>
                                    <option value="Chinese">Chinese</option>
                                    <option value="Croatian">Croatian</option>
                                    <option value="Czech">Czech</option>
                                    <option value="Danish">Danish</option>
                                    <option value="Dutch">Dutch</option>
                                    <option value="English" selected="" data-select2-id="select2-data-14-tkp1">English
                                    </option>
                                    <option value="Estonian">Estonian</option>
                                    <option value="Filipino">Filipino</option>
                                    <option value="Finnish">Finnish</option>
                                    <option value="French">French</option>
                                    <option value="German">German</option>
                                    <option value="Greek">Greek</option>
                                    <option value="Hebrew">Hebrew</option>
                                    <option value="Hindi">Hindi</option>
                                    <option value="Hungarian">Hungarian</option>
                                    <option value="Indonesian">Indonesian</option>
                                    <option value="Italian">Italian</option>
                                    <option value="Indonesian">Indonesian</option>
                                    <option value="Japanese">Japanese</option>
                                    <option value="Korean">Korean</option>
                                    <option value="Latvian">Latvian</option>
                                    <option value="Lithuanian">Lithuanian</option>
                                    <option value="Malay">Malay</option>
                                    <option value="Norwegian">Norwegian</option>
                                    <option value="Polish">Polish</option>
                                    <option value="Portuguese">Portuguese</option>
                                    <option value="Romanian">Romanian</option>
                                    <option value="Russian">Russian</option>
                                    <option value="Serbian">Serbian</option>
                                    <option value="Slovak">Slovak</option>
                                    <option value="Serbian">Serbian</option>
                                    <option value="Slovenian">Slovenian</option>
                                    <option value="Spanish">Spanish</option>
                                    <option value="Swedish">Swedish</option>
                                    <option value="Thai">Thai</option>
                                    <option value="Turkish">Turkish</option>
                                    <option value="Ukrainian">Ukrainian</option>
                                    <option value="Vietnamese">Vietnamese</option>
                                </select><span class="select2 select2-container select2-container--default" dir="ltr"
                                    data-select2-id="select2-data-13-pvtg" style="width: 320px;"><span
                                        class="selection"><span class="select2-selection select2-selection--single"
                                            role="combobox" aria-haspopup="true" aria-expanded="false" tabindex="0"
                                            aria-disabled="false" aria-labelledby="select2-select-language-container"
                                            aria-controls="select2-select-language-container"><span
                                                class="select2-selection__rendered" id="select2-select-language-container"
                                                role="textbox" aria-readonly="true" title="English"></span><span
                                                class="select2-selection__arrow" role="presentation"><b
                                                    role="presentation"></b></span></span></span><span
                                        class="dropdown-wrapper" aria-hidden="true"></span></span>
                                <div class="section-subtitle"><span>Writing style:</span></div>
                                <select id="select-style" class="ai-buddy-select select2-hidden-accessible"
                                    data-select2-id="select2-data-select-style" tabindex="-1" aria-hidden="true">
                                    <option value="Descriptive" selected="" data-select2-id="select2-data-16-91yw">
                                        Descriptive</option>
                                    <option value="Informative">Informative</option>
                                    <option value="Creative">Creative</option>
                                    <option value="Narrative">Narrative</option>
                                    <option value="Persuasive">Persuasive</option>
                                    <option value="Reflective">Reflective</option>
                                    <option value="Argumentative">Argumentative</option>
                                    <option value="Analytical">Analytical</option>
                                    <option value="Journalistic">Journalistic</option>
                                    <option value="Technical">Technical</option>
                                </select><span class="select2 select2-container select2-container--default" dir="ltr"
                                    data-select2-id="select2-data-15-hk13" style="width: 320px;"><span
                                        class="selection"><span class="select2-selection select2-selection--single"
                                            role="combobox" aria-haspopup="true" aria-expanded="false" tabindex="0"
                                            aria-disabled="false" aria-labelledby="select2-select-style-container"
                                            aria-controls="select2-select-style-container"><span
                                                class="select2-selection__rendered" id="select2-select-style-container"
                                                role="textbox" aria-readonly="true" title="Descriptive"></span><span
                                                class="select2-selection__arrow" role="presentation"><b
                                                    role="presentation"></b></span></span></span><span
                                        class="dropdown-wrapper" aria-hidden="true"></span></span>
                                <div class="section-subtitle"><span>Writing tone:</span></div>
                                <select id="select-tone" class="ai-buddy-select select2-hidden-accessible"
                                    data-select2-id="select2-data-select-tone" tabindex="-1" aria-hidden="true">
                                    <option value="Neutral" selected="" data-select2-id="select2-data-18-gnr5">Neutral
                                    </option>
                                    <option value="Formal">Formal</option>
                                    <option value="Assertive">Assertive</option>
                                    <option value="Cheerful">Cheerful</option>
                                    <option value="Humorous">Humorous</option>
                                    <option value="Informal">Informal</option>
                                    <option value="Inspirational">Inspirational</option>
                                    <option value="Professional">Professional</option>
                                    <option value="Coincidental">Coincidental</option>
                                    <option value="Emotional">Emotional</option>
                                    <option value="Persuasive">Persuasive</option>
                                    <option value="Supportive">Supportive</option>
                                    <option value="Sarcastic">Sarcastic</option>
                                    <option value="Condescending">Condescending</option>
                                    <option value="Skeptical">Skeptical</option>
                                    <option value="Narrative">Narrative</option>
                                    <option value="Journalistic">Journalistic</option>
                                </select><span class="select2 select2-container select2-container--default" dir="ltr"
                                    data-select2-id="select2-data-17-was8" style="width: 320px;"><span
                                        class="selection"><span class="select2-selection select2-selection--single"
                                            role="combobox" aria-haspopup="true" aria-expanded="false" tabindex="0"
                                            aria-disabled="false" aria-labelledby="select2-select-tone-container"
                                            aria-controls="select2-select-tone-container"><span
                                                class="select2-selection__rendered" id="select2-select-tone-container"
                                                role="textbox" aria-readonly="true" title="Neutral"></span><span
                                                class="select2-selection__arrow" role="presentation"><b
                                                    role="presentation"></b></span></span></span><span
                                        class="dropdown-wrapper" aria-hidden="true"></span></span>
                                <div class="section" id="post-tags-box" style="margin-top: 10px;">
                                    <div class="section-title">Tags</div>
                                    <div class="section-content">
                                        <div class="section-field">
                                            <textarea placeholder="Tags will be generated here" id="post-tags"
                                                class="dependent-fields" disabled=""></textarea>
                                            <div class="drop-down-box-wrapper"
                                                style="display: flex; flex-direction: column; align-items: flex-start; gap: 5px">
                                                <div class="section-button-box">
                                                    <button type="button"
                                                        class="ai-buddy-button dependent-fields aig-button-generate-tags"
                                                        >Generate Tags</button>
                                                </div>
                                            </div>
                                            <div class="running-generation" style="display: none;">
                                                <div class="running-generation-loader">
                                                    <div class="running-generation-sub-title">
                                                        Generating tags...
                                                        <span class="running-generation-count">00:00</span>
                                                    </div>
                                                    <div class="progress-bar-box"><span class="progress-bar"
                                                            role="progressbar" style="width: 0%;"></span></div>
                                                </div>
                                                <button class="ai-buddy-button outline button-abort">Cancel</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="section" id="post-faq-box" style="margin-top: 10px;">
                                    <div class="section-title">FAQ</div>
                                    <div class="section-content">
                                        <div class="section-field">
                                            <textarea placeholder="FAQ will be generated here" id="post-faq"
                                                class="dependent-fields" disabled=""></textarea>
                                            <div class="drop-down-box-wrapper"
                                                style="display: flex; flex-direction: column; align-items: flex-start; gap: 5px">
                                                <div class="section-button-box" style="display: flex; gap: 10px;">
                                                    <button type="button"
                                                        class="ai-buddy-button dependent-fields aig-button-generate-faq"
                                                        >Generate FAQ</button>
                                                    <button type="button"
                                                        id="aig-refactor-faq-btn"
                                                        class="ai-buddy-button outline"
                                                        >Refactor FAQ</button>
                                                    <!-- Inline script for FAQ button removed. Functionality is now in generate_faq_button.js -->
                                                </div>
                                            </div>
                                            <div class="running-generation" style="display: none;">
                                                <div class="running-generation-loader">
                                                    <div class="running-generation-sub-title">
                                                        Generating FAQ...
                                                        <span class="running-generation-count">00:00</span>
                                                    </div>
                                                    <div class="progress-bar-box"><span class="progress-bar"
                                                            role="progressbar" style="width: 0%;"></span></div>
                                                </div>
                                                <button class="ai-buddy-button outline button-abort">Cancel</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="ai-buddy-button button-full aig-button-create-post"
                                    disabled="">Create post</button>
                            </div>


                            <div class="modal-overlay" id="prompts-modal-overlay" style="display: none;"></div>

                            <div class="modal-window" id="prompts-modal" style="display: none;">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <div class="section-title">Commands</div>
                                        <div class="modal-close"><span class="aibuddy-close"></span></div>
                                    </div>
                                    <div class="modal-body">
                                        <div class="ai-buddy-container">
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <div class="section-field-information">
                                                            <span class="aibuddy-information"></span> The commands serve as
                                                            a precise inquiry that is transmitted to the AI. The values
                                                            within the curly brackets will be substituted with the
                                                            information from the related category.
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for Title</span>
                                                            <textarea
                                                                id="prompt-title-template">Write a title for an article about "{TOPIC}" in {LANGUAGE}. Style: {WRITING_STYLE}. Tone: {WRITING_TONE}.  No additional word, no additional remark, no additional answer. Just respond with that has been asked of you. </textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for Sections</span>
                                                            <textarea
                                                              id="prompt-section-template">Write {SECTIONS_COUNT} consecutive headings for an article about "{TOPIC}", in {LANGUAGE}. Style: {WRITING_STYLE}. Tone: {WRITING_TONE}.  Use Markdown for the headings (## ). No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.</textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for Content</span>
                                                            <textarea
                                                                id="prompt-content-template">Write an article about "{TITLE}" in {LANGUAGE}. The article is organized by the following headings: {SECTIONS}. Write {PARAGRAPHS_COUNT} paragraphs for each heading separately.  Use Markdown for formatting. Add an introduction by \"===INTRO: \" and a conclusion by \"===OUTRO: \". Content needs to have a table in HTML FORMAT. Don't use ---- for table. Generate table inside html code instead. Style: {WRITING_STYLE}. Tone: {WRITING_TONE}. Each paragraph needs to be 3-4 sentences at max. No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.</textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for FAQ</span>
                                                            <textarea
                                                                id="prompt-faq-template" style="max-width: 450px;">Generate 10-15 relevant FAQ questions and answers for a blog post with these details: Title: "{TITLE}", Content: {CONTENT}, Sections: {SECTIONS}, Excerpt: {EXCERPT}, Language: {LANGUAGE}, Style: {WRITING_STYLE}, Tone: {WRITING_TONE}. Format the questions and answers as numbered pairs, with each question starting with a number and a dot (e.g., "1. Question") followed by its answer on the next line. No additional remarks.</textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for Excerpt</span>
                                                            <textarea
                                                                id="prompt-excerpt-template">Write an SEO optimized excerpt for an article "{TITLE}" in {LANGUAGE}. Style: {WRITING_STYLE}. Tone: {WRITING_TONE}. Current Content of Article: {CONTENT}. The excerpt should be related to title and content. Must be between 120 and 160 characters. No additional word, no additional remark, no additional answer. Just respond with that has been asked of you.</textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-field">
                                                        <label class="section-subtitle">
                                                            <span>Command for Tags</span>
                                                            <textarea
                                                                id="prompt-tags-template" style="max-width: 450px;">Generate SEO-optimized tags for a blog post with these details: Title: "{TITLE}", Content: {CONTENT}, Sections: {SECTIONS}, Excerpt: {EXCERPT}, Language: {LANGUAGE}, Style: {WRITING_STYLE}, Tone: {WRITING_TONE}. Generate 15-30 relevant tags, each tag should be 1-3 words. Format as comma-separated list. First letter of Each tag needs to be capitalized No additional remarks.</textarea>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="section">
                                                <div class="section-content">
                                                    <div class="section-button-box section-button-box-full">
                                                        <button type="button"
                                                            class="ai-buddy-button gray button-model-params-close">Cancel</button>
                                                        <button
                                                            class="ai-buddy-button right-alignment button-model-params-close">Apply</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php
}

 
// Adds FAQ JSON-LD schema to the head of singular post pages if FAQ data exists.
add_action('wp_head', function () {
    if (is_singular('post')) {
        global $post;
        error_log('wp_head hook triggered for post ID: ' . $post->ID);
        $faq_json_ld = get_post_meta($post->ID, '_aig_faq_json_ld', true);
        if (!empty($faq_json_ld) && is_array($faq_json_ld)) {
            error_log('FAQ JSON-LD meta found for post ID: ' . $post->ID);
            $json_ld_output = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => $faq_json_ld,
            ];
            $json_ld_encoded = wp_json_encode($json_ld_output, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            error_log('FAQ JSON-LD output: ' . $json_ld_encoded);
            echo '<script type="application/ld+json">' . $json_ld_encoded . '</script>';
        } else {
            error_log('No FAQ JSON-LD meta found or empty for post ID: ' . $post->ID);
        }
    } else {
        error_log('wp_head hook called but not a singular post.');
    }
});
