document.addEventListener('DOMContentLoaded', function() {
    // Comprehensive logging of all settings
    console.group('Easy AI Chat Settings');
    console.log('Full Settings Object:', window.easyAIChatSettings);
    
    // Destructure settings with fallbacks
    const {
        button_color = '#238a9d',
        plugin_url,
        ai_model,
        gemini_api_key
    } = window.easyAIChatSettings || {};

    console.log('Button Color:', button_color);
    console.log('Plugin URL:', plugin_url);
    console.log('AI Model:', ai_model);
    console.groupEnd();

    // Debug logging
    console.log('easyAIChatSettings:', easyAIChatSettings);

    // Safely get DOM elements
    // Note: sendButton, chatHeader, aiMessages might be inside the dynamically loaded aiscript.html
    // We will select them later, after the chat window is potentially visible.
    const chatButton = document.querySelector('.chat-button'); // This might refer to the initial button if one exists, or be unused if only the icon is used.
    const inputContainer = document.querySelector('.input-container'); // Likely inside aiscript.html
    const userInput = document.getElementById('userInput'); // Inside aiscript.html
    const chatBox = document.querySelector('.chat-box'); // Inside aiscript.html
    const chatbotContainer = document.querySelector('#easy-ai-chat'); // Container for the shortcode content

    // Apply button color from settings
    const buttonColor = easyAIChatSettings.button_color || '#238a9d';
    console.log('Applying Button Color:', buttonColor);

    // Function to apply colors dynamically
    function applyChatStyles() {
        const sendButton = document.getElementById('sendButton'); // Correct ID selector
        const chatHeader = document.querySelector('#easy-ai-chat-window .chat-header');
        const aiMessages = document.querySelectorAll('#easy-ai-chat-window .ai-message'); // Select all AI messages

        if (sendButton) {
            sendButton.style.backgroundColor = buttonColor;
            sendButton.style.color = 'white'; // Keep text white for contrast
            // sendButton.style.borderColor = buttonColor; // Border might not be needed
        } else {
            console.log('Send button not found yet.');
        }

        if (chatHeader) {
            chatHeader.style.backgroundColor = buttonColor;
            chatHeader.style.color = 'white'; // Ensure header text is readable
        } else {
             console.log('Chat header not found yet.');
        }

        aiMessages.forEach(msg => {
             // Avoid changing the loading message background
            if (!msg.classList.contains('loading')) {
                 msg.style.backgroundColor = buttonColor;
                 msg.style.color = 'white'; // Ensure AI message text is readable
            }
        });
         console.log(`Applied styles to ${aiMessages.length} AI messages.`);
    }

    // Apply styles initially if elements are already present (less likely but possible)
    applyChatStyles();

    // --- Existing message sending logic ---

    // Existing message sending logic
    async function sendMessage(event) {
        event.preventDefault();

        // Existing code for sending message
        const userInput = document.getElementById('userInput');
        const chatBox = document.querySelector('.chat-box');
        const loadingIndicator = document.getElementById('loadingIndicator');

        if (!userInput || !chatBox) return;

        const userMessage = userInput.value.trim();
        if (userMessage === '') return;

        // Add user message to chat
        const userMessageElement = document.createElement('div');
        userMessageElement.className = 'message user-message';
        userMessageElement.textContent = userMessage;
        chatBox.appendChild(userMessageElement);

        // Show loading indicator
        if (loadingIndicator) {
            loadingIndicator.style.display = 'block';
        }

        // Clear input
        userInput.value = '';

        try {
            // Prepare full message with pre-prompt
            const prependedMessage = (easyAIChatSettings.pre_prompt || '') + ' ' + userMessage;

            // Extensive logging of API call details
            console.group('API Call Details');
            console.log('API Endpoint: /wp-json/easy-ai-chat/v1/chat');
            console.log('Message Length:', prependedMessage.length);
            console.log('AI Model:', easyAIChatSettings.ai_model);
            console.groupEnd();

            const response = await fetch('/wp-json/easy-ai-chat/v1/chat', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    message: prependedMessage,
                    model: easyAIChatSettings.ai_model || 'gemini'
                })
            });

            // Handle response
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const data = await response.json();

            // Hide loading indicator
            if (loadingIndicator) {
                loadingIndicator.style.display = 'none';
            }

            // Add AI response to chat
            const aiMessageElement = document.createElement('div');
            aiMessageElement.className = 'message ai-message';
            aiMessageElement.textContent = data.message;
            chatBox.appendChild(aiMessageElement);

            // Scroll to bottom
            chatBox.scrollTop = chatBox.scrollHeight;

        } catch (error) {
            console.error('Error sending message:', error);

            // Hide loading indicator
            if (loadingIndicator) {
                loadingIndicator.style.display = 'none';
            }

            // Show error to user
            const errorMessageElement = document.createElement('div');
            errorMessageElement.className = 'message error-message';
            errorMessageElement.textContent = `Error: ${error.message}`;
            chatBox.appendChild(errorMessageElement);
        }
    }

    // --- Event listeners need to be attached after aiscript.html is loaded ---
    // We'll attach them inside the chatIcon click listener or use event delegation if needed.

    // --- Chat Icon Creation and Logic ---
    const chatIcon = document.createElement('div');
    chatIcon.classList.add('chat-icon');
    // Apply button color to the chat icon itself
    chatIcon.style.backgroundColor = buttonColor;
    chatIcon.style.backgroundImage = 'url(' + (plugin_url || '') + 'assets/icon2.jpg)'; // Use plugin_url safely
    chatIcon.style.backgroundSize = 'cover';
    chatIcon.style.backgroundPosition = 'center';
    chatIcon.style.width = '60px';
    chatIcon.style.height = '60px';
    chatIcon.style.borderRadius = '50%';
    chatIcon.style.position = 'fixed';
    chatIcon.style.bottom = '20px';
    chatIcon.style.right = '20px';
    chatIcon.style.zIndex = '1000';
    chatIcon.style.cursor = 'pointer';
    chatIcon.style.boxShadow = '0 2px 5px rgba(0,0,0,0.2)'; // Add a subtle shadow

    // Add assistant icon
    const assistantIcon = document.createElement('img');
    assistantIcon.src = (plugin_url || '') + 'assets/assistant.png';
    assistantIcon.style.width = '40px';
    assistantIcon.style.height = '40px';
    assistantIcon.style.position = 'absolute';
    assistantIcon.style.top = '50%';
    assistantIcon.style.left = '50%';
    assistantIcon.style.transform = 'translate(-50%, -50%)';
    chatIcon.appendChild(assistantIcon);

    document.body.appendChild(chatIcon);

    // Hover effect for chat icon
    chatIcon.addEventListener('mouseenter', () => chatIcon.style.opacity = '0.8');
    chatIcon.addEventListener('mouseleave', () => chatIcon.style.opacity = '1');


    // Toggle chat window visibility and apply styles/listeners when shown
    const chatWindow = document.getElementById('easy-ai-chat-window');
    if (chatWindow) {
        chatWindow.style.display = 'none'; // Initially hide

        chatIcon.addEventListener('click', function() {
            const isVisible = chatWindow.style.display === 'block';
            chatWindow.style.display = isVisible ? 'none' : 'block';

            // If showing the window, apply styles and attach listeners
            if (!isVisible) {
                console.log('Chat window opened, applying styles and attaching listeners.');
                applyChatStyles(); // Apply styles when window becomes visible

                // Attach listeners only once after the window is potentially populated
                const sendButton = document.getElementById('sendButton');
                const userInput = document.getElementById('userInput');

                if (sendButton && !sendButton.hasAttribute('data-listener-attached')) {
                     sendButton.addEventListener('click', sendMessage);
                     sendButton.setAttribute('data-listener-attached', 'true'); // Mark as attached
                     console.log('Send button listener attached.');
                } else if (sendButton) {
                     console.log('Send button listener already attached.');
                } else {
                     console.log('Send button not found for listener attachment.');
                }

                if (userInput && !userInput.hasAttribute('data-listener-attached')) {
                    userInput.addEventListener('keypress', function(e) {
                        if (e.key === 'Enter') {
                            sendMessage(e);
                        }
                    });
                    userInput.setAttribute('data-listener-attached', 'true'); // Mark as attached
                    console.log('User input listener attached.');
                } else if (userInput) {
                     console.log('User input listener already attached.');
                } else {
                     console.log('User input not found for listener attachment.');
                }

                 // Use MutationObserver to apply styles to new AI messages
                 const chatBoxObserver = new MutationObserver((mutationsList) => {
                     for(const mutation of mutationsList) {
                         if (mutation.type === 'childList') {
                             mutation.addedNodes.forEach(node => {
                                 // Check if the added node is an AI message element
                                 if (node.nodeType === 1 && node.classList.contains('ai-message') && !node.classList.contains('loading')) {
                                     node.style.backgroundColor = buttonColor;
                                     node.style.color = 'white';
                                     console.log('Applied style to new AI message.');
                                 }
                             });
                         }
                     }
                 });

                 const chatBoxElement = document.getElementById('chatBox');
                 if (chatBoxElement) {
                     chatBoxObserver.observe(chatBoxElement, { childList: true });
                     console.log('MutationObserver attached to chatBox.');
                 } else {
                      console.log('ChatBox element not found for MutationObserver.');
                 }

            } else {
                 console.log('Chat window closed.');
                 // Optionally disconnect observer when hidden: chatBoxObserver.disconnect();
            }

            // Add disclaimer to chat window
            let disclaimerElement = chatWindow.querySelector('.disclaimer');
            if (!disclaimerElement) {
                disclaimerElement = document.createElement('div');
                disclaimerElement.className = 'disclaimer';
                disclaimerElement.style.fontSize = '0.8em';
                disclaimerElement.style.color = '#888';
                disclaimerElement.style.marginTop = '10px';
                disclaimerElement.style.textAlign = 'center';
                chatWindow.appendChild(disclaimerElement);
            }
            disclaimerElement.textContent = easyAIChatSettings.disclaimer || '*This virtual assistant provides general information only, not legal advice. By using this service, you agree to our terms and conditions.*';

        });
    } else {
        console.error('Chat window element (#easy-ai-chat-window) not found.');
    }
});
