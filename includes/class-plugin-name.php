<?php

// Prevent direct access to this file
if (!defined('ABSPATH')) {
    exit;
}

class Easy_AI_Chat_Embed {
    public function run() {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'settings_init'));
        
        // Ensure REST API is initialized early
        add_action('rest_api_init', array($this, 'register_rest_api'), 5);
    }

    public function register_rest_api() {
        // Check if register_rest_route function exists
        if (!function_exists('register_rest_route')) {
            return;
        }

        // Attempt to register route
        $route_registered = register_rest_route('easy-ai-chat/v1', '/chat', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_chat_query'),
            'permission_callback' => function() {
                return true;
            },
            'args' => array(
                'message' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return is_string($param) && !empty(trim($param));
                    }
                )
            )
        ));
    }

    public function handle_chat_query(WP_REST_Request $request) {
        // Check rate limiting
        $rate_limit_result = $this->check_rate_limit();
        if (is_wp_error($rate_limit_result)) {
            return $rate_limit_result;
        }

        // Get parameters from request
        $parameters = $request->get_json_params();
        
        // Validate input
        if (!isset($parameters['message'])) {
            return new WP_Error(
                'no_message', 
                'No message provided', 
                array('status' => 400)
            );
        }

        // Sanitize and validate message
        $user_message = sanitize_text_field($parameters['message']);
        $model = 'gemini';

        // Retrieve settings
        $settings = get_option('easy_ai_chat_settings');
        
        // Validate API key
        $api_key = $settings['api_key'] ?? '';
        
        if (empty($api_key)) {
            return new WP_Error(
                'no_api_key', 
                'No API key configured', 
                array('status' => 403)
            );
        }

        try {
            // Validate pre-prompt and user message
            if (empty(trim($settings['pre_prompt'] ?? '')) && empty(trim($user_message))) {
                return new WP_Error(
                    'empty_message', 
                    'Both pre-prompt and user message are empty', 
                    array('status' => 400)
                );
            }

            // Use gemini-2.5-flash model exclusively
            $selected_model = 'gemini-2.5-flash';

            // Gemini API call with updated endpoint and request structure
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $selected_model . ':generateContent?key=' . $api_key;
            
            // Construct contents with careful validation
            $contents = [];
            
            // Add pre-prompt if it's not empty
            if (!empty(trim($settings['pre_prompt'] ?? ''))) {
                $contents[] = [
                    'role' => 'user',
                    'parts' => [['text' => trim($settings['pre_prompt'])]]
                ];
            }

            // Always add user message
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $user_message]]
            ];

            $body = json_encode([
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 2048,
                    'topP' => 0.8,
                    'topK' => 10
                ],
                // Add safety settings to ensure response generation
                'safetySettings' => [
                    [
                        'category' => 'HARM_CATEGORY_HARASSMENT',
                        'threshold' => 'BLOCK_NONE'
                    ],
                    [
                        'category' => 'HARM_CATEGORY_HATE_SPEECH',
                        'threshold' => 'BLOCK_NONE'
                    ],
                    [
                        'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                        'threshold' => 'BLOCK_NONE'
                    ],
                    [
                        'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                        'threshold' => 'BLOCK_NONE'
                    ]
                ]
            ]);

            $response = wp_remote_post($url, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body' => $body,
                'timeout' => 30
            ]);

            // Check for WP HTTP API errors
            if (is_wp_error($response)) {
                return new WP_Error(
                    'api_request_failed', 
                    'Failed to connect to Gemini API: ' . $response->get_error_message(), 
                    array('status' => 500)
                );
            }

            // Check response code
            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);
            
            if ($response_code !== 200) {
                return new WP_Error(
                    'api_error', 
                    'Gemini API returned an error: ' . $response_body, 
                    array('status' => $response_code)
                );
            }

            // More robust response parsing
            $response_data = json_decode($response_body, true);

            // Enhanced AI response extraction with comprehensive logging
            $ai_response = 'No response generated';
            try {
                // Multiple extraction attempts with detailed logging
                $extraction_attempts = [
                    // Attempt 1: Standard nested path
                    function() use ($response_data) {
                        return $response_data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                    },
                    // Attempt 2: Alternative nested path
                    function() use ($response_data) {
                        return $response_data['candidates'][0]['text'] ?? null;
                    },
                    // Attempt 3: Completely flat structure
                    function() use ($response_data) {
                        return $response_data['text'] ?? null;
                    }
                ];

                foreach ($extraction_attempts as $attempt) {
                    $result = $attempt();
                    if ($result !== null) {
                        $ai_response = $result;
                        break;
                    }
                }

                // If no response found, log all possible paths
                if ($ai_response === 'No response generated') {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        wp_debug_log('CRITICAL: Could not extract response from any known path');
                        wp_debug_log('Candidate Keys: ' . implode(', ', array_keys($response_data['candidates'][0] ?? [])));
                        wp_debug_log('Response Data Keys: ' . implode(', ', array_keys($response_data)));
                    }
                }
            } catch (Exception $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    wp_debug_log('CRITICAL RESPONSE EXTRACTION ERROR:');
                    wp_debug_log('Exception: ' . $e->getMessage());
                    wp_debug_log('Trace: ' . $e->getTraceAsString());
                }
                $ai_response = 'Error processing API response';
            }

            // Fallback if response is empty
            if (empty(trim($ai_response))) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    wp_debug_log('FINAL FALLBACK: Empty AI Response');
                }
                $ai_response = 'No meaningful response could be generated.';
            }

            // Return response
            return rest_ensure_response(array(
                'success' => true,
                'message' => $ai_response
            ));

        } catch (Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                wp_debug_log('Unexpected Error in Chat API: ' . $e->getMessage());
            }
            return new WP_Error(
                'unexpected_error', 
                'An unexpected error occurred: ' . $e->getMessage(), 
                array('status' => 500)
            );
        }
    }

    /**
     * Enqueue the JavaScript that will render the chatbot.
     */
    public function enqueue_scripts() {
        // Retrieve settings, using default values if not set
        $settings = get_option('easy_ai_chat_settings', array());

        // Ensure the script path is correct.
        wp_enqueue_script('easy-ai-chat', plugins_url('assets/js/chatbot-embed.js', dirname(__FILE__)), array(), '1.0.0', true);

        // Default values for settings
        $default_settings = array(
            'plugin_url' => plugins_url('/', dirname(__FILE__)),
            'button_color' => '#238a9d', // Ensure default color
            'pre_prompt' => '',
        );

        // Explicitly select settings to pass to JavaScript for security
        $localized_settings = array(
            'plugin_url' => plugins_url('/', dirname(__FILE__)),
            'button_color' => isset($settings['button_color']) && preg_match('/^#[a-fA-F0-9]{6}$/', $settings['button_color'])
                ? $settings['button_color']
                : '#238a9d', // Default color if invalid or not set
            'pre_prompt' => isset($settings['pre_prompt']) ? $settings['pre_prompt'] : '',
            'disclaimer' => isset($settings['disclaimer']) ? $settings['disclaimer'] : '',
            'ai_model' => 'gemini-2.5-flash' // Fixed model - no longer configurable
            // DO NOT pass the api_key here
        );

        // Localize script to pass selected PHP variables to JavaScript.
        wp_localize_script('easy-ai-chat', 'easyAIChatSettings', $localized_settings);
    }

    /**
     * Render the chatbot by including the aiscript.html template.
     * Note: The settings are passed via wp_localize_script in enqueue_scripts,
     * so we don't need to inject them here again.
     *
     * @return string The rendered HTML of the chatbot.
     */
    public function render_chatbot() {
        $file_path = plugin_dir_path(dirname(__FILE__)) . 'assets/js/aiscript.html';
        if (!file_exists($file_path)) {
            // Log error if debug is enabled
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('Easy AI Chatbot Error: aiscript.html not found at ' . $file_path);
            }
            return '<p>Error: Chatbot interface file not found.</p>';
        }

        // Read the content of the HTML template
        $content = file_get_contents($file_path);

        // Return the content directly. JavaScript will handle settings.
        return $content;
    }

    public function add_admin_menu() {
        add_options_page(
            'Notary Bot Settings',
            'Notary Bot',
            'manage_options',
            'notary_bot',
            array($this, 'settings_page')
        );
    }

    public function settings_init() {
        register_setting(
            'easyAIChat', 
            'easy_ai_chat_settings', 
            array(
                'type' => 'object',
                'description' => 'Easy AI Chat Settings',
                'default' => array(
                    'button_color' => '#238a9d',
                    'api_key' => '',
                    'ai_model' => 'gemini'
                ),
                'show_in_rest' => array(
                    'schema' => array(
                        'type' => 'object',
                        'properties' => array(
                            'button_color' => array(
                                'type' => 'string',
                                'pattern' => '^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$',
                                'description' => 'Button color in hex format'
                            ),
                            'api_key' => array(
                                'type' => 'string',
                                'description' => 'Google Gemini API Key'
                            ),
                            'ai_model' => array(
                                'type' => 'string',
                                'enum' => array('gemini-2.5-flash'),
                                'description' => 'AI Model Selection'
                            )
                        )
                    )
                ),
                'sanitize_callback' => array(__CLASS__, 'sanitize_settings')
            )
        );

        add_settings_section(
            'easy_ai_chat_section',
            __('Chatbot Settings', 'notary-bot-free-1'),
            null,
            'easyAIChat'
        );

        add_settings_field(
            'button_color',
            __('Button Color', 'notary-bot-free-1'),
            array($this, 'render_button_color_field'),
            'easyAIChat',
            'easy_ai_chat_section',
            array(
                'label_for' => 'button_color',
                'class' => 'easy_ai_chat_row',
                'easy_ai_chat_custom_data' => 'custom',
            )
        );

        add_settings_field(
            'api_key',
            __('Google Gemini API Key', 'notary-bot-free-1'),
            array($this, 'render_api_key_field'),
            'easyAIChat',
            'easy_ai_chat_section',
            array(
                'label_for' => 'api_key',
                'class' => 'easy_ai_chat_row',
                'easy_ai_chat_custom_data' => 'custom',
            )
        );

        add_settings_field(
            'pre_prompt',
            __('Pre-Prompt', 'notary-bot-free-1'),
            array($this, 'render_pre_prompt_field'),
            'easyAIChat',
            'easy_ai_chat_section',
            array(
                'label_for' => 'pre_prompt',
                'class' => 'easy_ai_chat_row',
            )
        );

        add_settings_field(
            'disclaimer',
            __('Disclaimer', 'notary-bot-free-1'),
            array($this, 'render_disclaimer_field'),
            'easyAIChat',
            'easy_ai_chat_section',
            array(
                'label_for' => 'disclaimer',
                'class' => 'easy_ai_chat_row',
            )
        );

        // Add new section for model information and upgrade
        add_settings_section(
            'easy_ai_chat_model_section',
            __('Model Information & Upgrade', 'notary-bot-free-1'),
            null,
            'easyAIChat'
        );

        add_settings_field(
            'model_info',
            __('Current Model', 'notary-bot-free-1'),
            array($this, 'render_model_info_field'),
            'easyAIChat',
            'easy_ai_chat_model_section',
            array(
                'label_for' => 'model_info',
                'class' => 'easy_ai_chat_row',
            )
        );

        add_settings_field(
            'upgrade_options',
            __('Upgrade to Pro', 'notary-bot-free-1'),
            array($this, 'render_upgrade_field'),
            'easyAIChat',
            'easy_ai_chat_model_section',
            array(
                'label_for' => 'upgrade_options',
                'class' => 'easy_ai_chat_row',
            )
        );
    }

    public function render_disclaimer_field($args) {
        $options = get_option('easy_ai_chat_settings');
        $disclaimer = isset($options['disclaimer']) ? $options['disclaimer'] : '';
        ?>
        <textarea
            id="easy_ai_chat_disclaimer"
            name="easy_ai_chat_settings[disclaimer]"
            rows="4"
            cols="50"
            placeholder="Enter the disclaimer text."
        ><?php echo esc_textarea($disclaimer); ?></textarea>
        <p class="description">Enter the disclaimer text that will be displayed in the chat window.</p>
        <?php
    }

    public function render_button_color_field($args) {
        $settings = get_option('easy_ai_chat_settings');
        $button_color = isset($settings['button_color']) ? $settings['button_color'] : '#238a9d';
        ?>
        <input 
            type="color" 
            id="easy_ai_chat_button_color" 
            name="easy_ai_chat_settings[button_color]" 
            value="<?php echo esc_attr($button_color); ?>" 
        />
        <label for="easy_ai_chat_button_color">
            Choose the button color for the chat interface
        </label>
        <?php
    }

    public function render_api_key_field($args) {
        $options = get_option('easy_ai_chat_settings');
        ?>
        <input type="text" id="<?php echo esc_attr($args['label_for']); ?>" name="easy_ai_chat_settings[<?php echo esc_attr($args['label_for']); ?>]" value="<?php echo esc_attr($options[$args['label_for']] ?? ''); ?>" class="regular-text">
        <a href="https://aistudio.google.com/app/apikey" target="_blank">Get API Key</a>
        <?php
    }


    public function render_pre_prompt_field($args) {
        $options = get_option('easy_ai_chat_settings');
        $default_pre_prompt = "YOU ARE Sarah, a online notary and paralegal expert and you work for eonlinenotary.com . You have a bubbly yet professional attitude and you like reminding people they can get notarized online for only \$25 by visiting eonlinenotary.com get started page. \n\nThey can also rent you for a fee per month \nOur AI-powered notary chatbot is now available for just \$6 per month for first 100 users! Imagine having a 24/7 legal assistant that can answer complex questions, generate custom forms and save you time.";
        $pre_prompt = isset($options['pre_prompt']) ? $options['pre_prompt'] : $default_pre_prompt;
        ?>
        <textarea 
            id="easy_ai_chat_pre_prompt" 
            name="easy_ai_chat_settings[pre_prompt]" 
            rows="4" 
            cols="50"
            maxlength="500"
            placeholder="Enter a pre-prompt to customize AI behavior. This text will be added before each user message."
        ><?php echo esc_textarea($pre_prompt); ?></textarea>
        <p class="description">Edit this box with your personal details to customize the chat box responses. (Free version limited to 500 characters)</p>
        <?php
    }

    public function render_model_info_field($args) {
        ?>
        <div style="background-color: #f8f9fa; padding: 15px; border-radius: 6px; border-left: 4px solid #1e4d80;">
            <h4 style="margin: 0 0 10px 0; color: #1e4d80;">Current AI Model</h4>
            <p style="margin: 0; font-weight: bold; color: #333;">Gemini 2.5 Flash</p>
            <p style="margin: 5px 0 0 0; font-size: 0.9em; color: #666;">
                This is the current model powering your chatbot. It provides fast, reliable responses for notary and legal assistance.
            </p>
        </div>
        <?php
    }

    public function render_upgrade_field($args) {
        ?>
        <div style="background-color: #fff3cd; padding: 15px; border-radius: 6px; border-left: 4px solid #ffc107; margin-top: 10px;">
            <h4 style="margin: 0 0 10px 0; color: #856404;">Unlock Premium Features</h4>
            <p style="margin: 0 0 15px 0; font-size: 0.9em; color: #856404;">
                Upgrade to access advanced features and remove limitations.
            </p>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="https://eonlinenotary.com/" target="_blank" class="button button-primary" style="background-color: #1e4d80; border-color: #1e4d80; text-decoration: none;">
                    🚀 Upgrade Now
                </a>
            </div>
            <div style="margin-top: 15px; font-size: 0.85em; color: #666;">
                <strong>Pro Features:</strong>
                <ul style="margin: 5px 0 0 20px; padding: 0;">
                    <li>Remove E online notary branding</li>
                    <li>Get access to quick start buttons to schedule from notary bot</li>
                    <li>No pre-prompt or restriction</li>
                    <li>Access to additional Gemini models</li>
                </ul>
            </div>
        </div>
        <?php
    }

    public function settings_page() {
        ?>
        
        <form action="options.php" method="post">
            <?php
            settings_fields( 'easyAIChat' );
            do_settings_sections( 'easyAIChat' );
            submit_button( 'Save Settings' );
            ?>
        </form>
        <?php
    }

    public static function sanitize_settings($input) {
        // Get existing settings
        $existing_settings = get_option('easy_ai_chat_settings', array());
        
        // Sanitized input to store
        $sanitized_input = $existing_settings;

        // Sanitize button color
        if (isset($input['button_color'])) {
            // Validate color input (must be a valid hex color)
            $color = sanitize_text_field($input['button_color']);
            $sanitized_input['button_color'] = preg_match('/^#[a-fA-F0-9]{6}$/', $color) ? $color : '#238a9d';
        }

        // Preserve API key if it's not empty
        if (isset($input['api_key']) && !empty(trim($input['api_key']))) {
            $api_key = sanitize_text_field($input['api_key']);
            $sanitized_input['api_key'] = $api_key;
        } else {
            unset($sanitized_input['api_key']);
        }

        // Preserve pre-prompt if set
        if (isset($input['pre_prompt'])) {
            $sanitized_input['pre_prompt'] = sanitize_textarea_field($input['pre_prompt']);
        }

        // Preserve disclaimer if set
        if (isset($input['disclaimer'])) {
            $sanitized_input['disclaimer'] = sanitize_textarea_field($input['disclaimer']);
        }

        return $sanitized_input;
    }

    /**
     * Check rate limiting for API requests
     */
    private function check_rate_limit() {
        // Rate limiting settings
        $max_requests_per_minute = 10;  // 10 requests per minute
        $max_requests_per_hour = 30;    // 30 requests per hour
        $max_requests_per_day = 100;    // 100 requests per day

        $current_time = time();
        $limit_data = get_option('easy_ai_chat_rate_limits', array());

        // Clean up old data (keep only last 24 hours)
        $cutoff_time = $current_time - (24 * 3600);
        if (isset($limit_data['requests']) && is_array($limit_data['requests'])) {
            $limit_data['requests'] = array_filter($limit_data['requests'], function($timestamp) use ($cutoff_time) {
                return $timestamp > $cutoff_time;
            });
        }

        // Count requests in different time windows
        $minute_start = $current_time - 60;
        $hour_start = $current_time - 3600;
        $day_start = $current_time - 86400;

        $requests_this_minute = 0;
        $requests_this_hour = 0;
        $requests_this_day = 0;

        if (isset($limit_data['requests']) && is_array($limit_data['requests'])) {
            foreach ($limit_data['requests'] as $timestamp) {
                if ($timestamp > $minute_start) $requests_this_minute++;
                if ($timestamp > $hour_start) $requests_this_hour++;
                if ($timestamp > $day_start) $requests_this_day++;
            }
        }

        // Check limits
        if ($requests_this_minute >= $max_requests_per_minute) {
            return new WP_Error(
                'rate_limit_exceeded', 
                'Too many requests. Please wait before sending another message.', 
                array('status' => 429)
            );
        }

        if ($requests_this_hour >= $max_requests_per_hour) {
            return new WP_Error(
                'rate_limit_exceeded', 
                'Hourly limit exceeded. Please wait before sending more messages.', 
                array('status' => 429)
            );
        }

        if ($requests_this_day >= $max_requests_per_day) {
            return new WP_Error(
                'rate_limit_exceeded', 
                'Daily limit exceeded. Please try again tomorrow.', 
                array('status' => 429)
            );
        }

        // Record this request
        if (!isset($limit_data['requests'])) {
            $limit_data['requests'] = array();
        }
        $limit_data['requests'][] = $current_time;
        update_option('easy_ai_chat_rate_limits', $limit_data);

        return true;
    }
}
