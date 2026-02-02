<?php
/**
 * Plugin Name: Notary Bot Free
 * Description: An easy-to-use plugin to embed an AI chatbot powered by Google Gemini, with customizable colors.
 * Version: 1.0.7
 * Author: Jeremy Mcdonell in Association with eonlinenotary.com
 * Author URI: https://eonlinenotary.com
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: notary-bot-free
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

// Include the core plugin class.
require_once plugin_dir_path(__FILE__) . 'includes/class-plugin-name.php';

// Run the plugin.
function nbfrun_plugin() {
    $plugin = new Easy_AI_Chat_Embed();
    $plugin->run();

    // Include the chat icon HTML and chatbot HTML
    add_action('wp_footer', function() {
        echo '<div id="chat-icon-container"></div>';
        ob_start();
        include(plugin_dir_path(__FILE__) . 'assets/js/chat-icon.html');
        $chat_icon_html = ob_get_clean();
        echo wp_kses_post($chat_icon_html);

        $file_path = plugin_dir_path(__FILE__) . 'assets/js/aiscript.html';
        
        // Use WordPress filesystem API instead of direct file operations
        if (!function_exists('WP_Filesystem')) {
            require_once(ABSPATH . 'wp-admin/includes/file.php');
        }
        
        if (WP_Filesystem()) {
            global $wp_filesystem;
            
            if ($wp_filesystem->exists($file_path)) {
                // Read and output the HTML file directly without escaping
                // This allows the CSS and JavaScript to work properly
                // Note: We intentionally don't escape this content as it's trusted HTML template
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $wp_filesystem->get_contents($file_path);
            } else {
                echo '<p>Error: Chatbot interface file not found.</p>';
            }
        } else {
            echo '<p>Error: Unable to access WordPress filesystem.</p>';
        }
    });
}
nbfrun_plugin();
?>
