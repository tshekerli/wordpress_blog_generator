<?php
/**
 * AI Generator Plugin - Settings Page
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class AIG_Settings_Page {

    private $options;

    public function __construct() {
        // Removed submenu registration from here to avoid conflicts
        add_action('admin_init', array($this, 'page_init'));
    }

    public function add_plugin_page() {
        add_submenu_page(
            'ai-generator',
            'AI Generator Settings',
            'Settings',
            'manage_options',
            'ai-generator-settings',
            array($this, 'create_admin_page')
        );
    }

    public function create_admin_page() {
        // Check if API key exists
        $api_key = get_option('aig_api_key');
        if (empty($api_key)) {
            // Removed this check to allow access to settings page even if API key is empty
            // echo '<div class="error"><p>Please enter your API key to access this feature.</p></div>';
            // return;
        }

        $this->options = get_option('aig_settings');
        ?>
        <div class="wrap">
            <h1>AI Generator Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('aig_settings_group');
                do_settings_sections('ai-generator-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function page_init() {
        // Handle 'aig_serper_api_key' saving when our settings form is submitted
        if ($_SERVER['REQUEST_METHOD'] == 'POST' &&
            isset($_POST['option_page']) && $_POST['option_page'] == 'aig_settings_group') {
            // Nonce is checked by options.php for 'aig_settings_group-options'
            if (isset($_POST['aig_serper_api_key'])) {
                $new_serper_key = sanitize_text_field(wp_unslash($_POST['aig_serper_api_key']));
                $old_serper_key = get_option('aig_serper_api_key');
                // Update if new key is not empty, OR if new key is empty AND old key was also empty/not set.
                if (!empty($new_serper_key) || empty($old_serper_key)) {
                    update_option('aig_serper_api_key', $new_serper_key);
                }
            }
        }

        register_setting(
            'aig_settings_group',
            'aig_settings', // This option will store settings like Gemini key
            array($this, 'sanitize')
        );

        add_settings_section(
            'aig_api_section',
            'API Settings',
            array($this, 'print_section_info'),
            'ai-generator-settings'
        );

        // Field for OpenAI API Key (handled as a separate option 'aig_api_key')
        add_settings_field(
            'api_key', // ID for the field
            'OpenAI API Key', // Title
            array($this, 'api_key_callback'),
            'ai-generator-settings',
            'aig_api_section'
        );

        // Field for Gemini API Key (stored in 'aig_settings' option array)
        add_settings_field(
            'gemini_api_key', // ID
            'Gemini API Key', // Title
            array($this, 'gemini_api_key_callback'), // Callback
            'ai-generator-settings', // Page
            'aig_api_section' // Section
        );

        // Field for Serper API Key (handled as a separate option 'aig_serper_api_key')
        add_settings_field(
            'serper_api_key', // ID
            'Serper API Key', // Title
            array($this, 'serper_api_key_callback'), // Callback
            'ai-generator-settings', // Page
            'aig_api_section' // Section
        );
    }

    public function sanitize($input) { // $input is $_POST['aig_settings']
        $current_aig_settings_option_value = get_option('aig_settings');
        if (!is_array($current_aig_settings_option_value)) {
            $current_aig_settings_option_value = array();
        }
        // Start with existing settings to preserve any keys not included in the current $input.
        $new_aig_settings_option_value = $current_aig_settings_option_value;

        // OpenAI API Key (handled as a separate option 'aig_api_key')
        // The form field name is 'aig_settings[api_key]'
        if (isset($input['api_key'])) {
            $new_openai_key = sanitize_text_field($input['api_key']);
            $old_openai_key = get_option('aig_api_key');
            // Update if new key is not empty, OR if new key is empty AND old key was also empty/not set.
            if (!empty($new_openai_key) || empty($old_openai_key)) {
                update_option('aig_api_key', $new_openai_key);
            }
        }
        // Ensure 'api_key' is NOT part of the 'aig_settings' option array itself, regardless of update.
        unset($new_aig_settings_option_value['api_key']);

        // Gemini API Key (part of 'aig_settings' option array)
        // The form field name is 'aig_settings[gemini_api_key]'
        if (isset($input['gemini_api_key'])) { // Check if the field was submitted
            $new_gemini_key = sanitize_text_field($input['gemini_api_key']);
            // $current_aig_settings_option_value was fetched at the start of the function
            $old_gemini_key = isset($current_aig_settings_option_value['gemini_api_key']) ? $current_aig_settings_option_value['gemini_api_key'] : '';

            // Update if new key is not empty, OR if new key is empty AND old key was also empty/not set.
            if (!empty($new_gemini_key) || empty($old_gemini_key)) {
                $new_aig_settings_option_value['gemini_api_key'] = $new_gemini_key;
            }
            // If the condition is false (meaning new_gemini_key is empty AND old_gemini_key was not empty),
            // $new_aig_settings_option_value['gemini_api_key'] retains its value from $current_aig_settings_option_value,
            // because $new_aig_settings_option_value was initialized with $current_aig_settings_option_value at the start.
        }
        // If 'gemini_api_key' was not in $input (e.g., field removed from form),
        // its value from $current_aig_settings_option_value is preserved in $new_aig_settings_option_value.

        // Serper API key is handled separately in page_init, so no specific logic here for it.
        // Any other fields that are part of 'aig_settings' and have form fields like 'aig_settings[other_field]'
        // would be preserved if not present in $input, or updated if present.

        return $new_aig_settings_option_value;
    }

    public function print_section_info() {
        print 'Enter your API settings below:';
    }

    public function api_key_callback() {
        printf(
            '<input type="password" id="api_key" name="aig_settings[api_key]" value="%s" />', // Name 'aig_settings[api_key]' ensures it's in $input for sanitize
            esc_attr(get_option('aig_api_key', '')) // Value is from the separate 'aig_api_key' option
        );
    }

    public function gemini_api_key_callback() {
        printf(
            '<input type="password" id="gemini_api_key" name="aig_settings[gemini_api_key]" value="%s" />',
            isset($this->options['gemini_api_key']) ? esc_attr($this->options['gemini_api_key']) : ''
        );
    }

    public function serper_api_key_callback() {
        printf(
            '<input type="text" id="aig_serper_api_key" name="aig_serper_api_key" value="%s" />',
            esc_attr(get_option('aig_serper_api_key', ''))
        );
        echo '<p class="description">Enter your API key for Serper to enable real-time web search capabilities.</p>';
    }
}

if (is_admin()) {
    new AIG_Settings_Page();
}