(function($) {
    'use strict';
    
    var SimpleChat = {
        currentChatUser: null,
        pollInterval: null,
        onlineUsersPoll: null,
        isTyping: false,
        typingTimeout: null,
        isMobile: window.innerWidth <= 768,
        
        init: function() {
            this.bindEvents();
            this.startPolling();
            this.initChatBubble();
            this.handleResize();
        },
        
        bindEvents: function() {
            // Window resize handling
            $(window).on('resize', this.handleResize.bind(this));
            
            // Send message
            $(document).on('click', '#sendButton', this.sendMessage.bind(this));
            
            // Send on Enter
            $(document).on('keydown', '#messageInput', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    SimpleChat.sendMessage();
                }
            });
            
            // Select user
            $(document).on('click', '.user-item', function() {
                var userId = $(this).data('user-id');
                SimpleChat.selectUser(userId);
            });
            
            // Update status
            $(document).on('change', '#userStatus', function() {
                SimpleChat.updateStatus($(this).val());
            });
            
            // Typing detection
            $(document).on('input', '#messageInput', function() {
                SimpleChat.setTyping(true);
                clearTimeout(SimpleChat.typingTimeout);
                SimpleChat.typingTimeout = setTimeout(function() {
                    SimpleChat.setTyping(false);
                }, 1000);
            });
            
            // Search users
            $(document).on('input', '#searchUsers', function() {
                var term = $(this).val().toLowerCase();
                $('.user-item').each(function() {
                    var name = $(this).find('.user-name').text().toLowerCase();
                    $(this).toggle(name.indexOf(term) > -1);
                });
            });
        },
        
        handleResize: function() {
            this.isMobile = window.innerWidth <= 768;
            if (!this.isMobile) {
                $('.chat-main').removeClass('active');
            }
        },
        
        initChatBubble: function() {
            $('#simpleChatBubble').on('click', function() {
                SimpleChat.toggleChatWindow();
            });
        },
        
        toggleChatWindow: function() {
            var $container = $('.simple-chat-window-wrapper');
            // If container is inside the page content (shortcode), this might not be needed
            // But if it's a fixed modal/overlay, we toggle it.
            // For this implementation, let's assume it might be hidden initially if triggered by bubble
            
            // Check if we are using the bubble mode (fixed position)
            if ($container.parent().hasClass('simple-chat-overlay') || $container.css('position') === 'fixed') {
                $container.fadeToggle();
            } else {
                // Shortcode mode: maybe scroll to it?
                $('html, body').animate({
                    scrollTop: $container.offset().top - 100
                }, 500);
            }
        },
        
        minimizeWindow: function() {
            $('.simple-chat-window-wrapper').fadeOut();
        },
        
        closeWindow: function() {
            $('.simple-chat-window-wrapper').fadeOut();
        },
        
        backToList: function() {
            if (this.isMobile) {
                $('.chat-main').removeClass('active');
            }
            this.currentChatUser = null;
        },
        
        startPolling: function() {
            // Poll for online users every 10s
            this.onlineUsersPoll = setInterval(this.loadOnlineUsers.bind(this), 10000);
            this.loadOnlineUsers();
            
            // Poll for messages every 3s
            this.pollInterval = setInterval(this.checkNewMessages.bind(this), 3000);
        },
        
        loadOnlineUsers: function() {
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_online',
                    nonce: simpleChat.nonce
                },
                success: function(response) {
                    if (response.success) {
                        SimpleChat.renderOnlineUsers(response.data.users);
                    }
                }
            });
        },
        
        renderOnlineUsers: function(users) {
            var $list = $('#usersList');
            var $count = $('#onlineUsersCount');
            var searchTerm = $('#searchUsers').val().toLowerCase();
            
            if (users.length === 0) {
                $list.html('<div class="loading-users">' + simpleChat.strings.no_users + '</div>');
                $count.text('0');
                return;
            }
            
            $count.text(users.length);
            
            // Preserve active state
            var activeId = this.currentChatUser;
            
            var html = '';
            var template = $('#userTemplate').html();
            
            if (!template) {
                // Fallback if template is missing
                users.forEach(function(user) {
                    var statusClass = user.status;
                    var statusText = simpleChat.strings[user.status] || user.status;
                    var isActive = (user.ID == activeId) ? 'active' : '';
                    
                    html += '<div class="user-item ' + isActive + '" data-user-id="' + user.ID + '">' +
                        '<div class="user-avatar">' +
                        '<img src="' + user.avatar + '" alt="' + user.display_name + '">' +
                        '<span class="status-badge ' + statusClass + '"></span>' +
                        '</div>' +
                        '<div class="user-details">' +
                        '<h4 class="user-name">' + user.display_name + '</h4>' +
                        '<p class="user-status-text">' + statusText + '</p>' +
                        '</div>' +
                        '</div>';
                });
            } else {
                // Use Mustache-like replacement if template exists (simplified)
                // Note: The provided template in PHP had {{}} syntax.
                // We'll manually build it here for robustness as we don't have a template engine loaded.
                users.forEach(function(user) {
                     var statusClass = user.status;
                    var statusText = simpleChat.strings[user.status] || user.status;
                    var isActive = (user.ID == activeId) ? 'active' : '';
                    
                    html += '<div class="user-item ' + isActive + '" data-user-id="' + user.ID + '">' +
                        '<div class="user-avatar">' +
                        '<img src="' + user.avatar + '" alt="' + user.display_name + '">' +
                        '<span class="status-badge ' + statusClass + '"></span>' +
                        '</div>' +
                        '<div class="user-details">' +
                        '<h4 class="user-name">' + user.display_name + '</h4>' +
                        '<p class="user-status-text">' + statusText + '</p>' +
                        '</div>' +
                        '</div>';
                });
            }
            
            $list.html(html);
            
            // Re-apply search filter
            if (searchTerm) {
                $('#searchUsers').trigger('input');
            }
        },
        
        selectUser: function(userId) {
            this.currentChatUser = userId;
            
            // Update UI
            $('.user-item').removeClass('active');
            $('.user-item[data-user-id="' + userId + '"]').addClass('active');
            
            // Show active chat area
            $('#chatWelcome').hide();
            $('#activeChat').css('display', 'flex'); // Ensure flex
            
            // Mobile transition
            if (this.isMobile) {
                $('.chat-main').addClass('active');
            }
            
            // Update header info
            var $userEl = $('.user-item[data-user-id="' + userId + '"]');
            var userName = $userEl.find('.user-name').text();
            var userAvatar = $userEl.find('img').attr('src');
            
            $('#chatUserName').text(userName);
            $('#chatUserAvatar').html('<img src="' + userAvatar + '" class="avatar">');
            
            // Load messages
            this.loadMessages();
            
            // Focus input
            setTimeout(function() {
                $('#messageInput').focus();
            }, 300);
        },
        
        loadMessages: function() {
            if (!this.currentChatUser) return;
            
            $('#messagesWrapper').hide();
            $('#loadingMessages').show();
            
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_get',
                    nonce: simpleChat.nonce,
                    other_user_id: this.currentChatUser,
                    last_message_id: 0
                },
                success: function(response) {
                    $('#loadingMessages').hide();
                    $('#messagesWrapper').show();
                    
                    if (response.success) {
                        SimpleChat.renderMessages(response.data.messages);
                        SimpleChat.scrollToBottom();
                    }
                }
            });
        },
        
        renderMessages: function(messages) {
            var $wrapper = $('#messagesWrapper');
            
            if (messages.length === 0) {
                $wrapper.html('<div class="no-messages" id="noMessages"><p>Nenhuma mensagem ainda.</p><p>Diga olá! 👋</p></div>');
                return;
            }
            
            var html = '';
            messages.forEach(function(msg) {
                var className = msg.is_me ? 'sent' : 'received';
                html += '<div class="message ' + className + '" data-message-id="' + msg.id + '">' +
                    '<div class="message-bubble">' +
                    SimpleChat.escapeHtml(msg.message) +
                    '<span class="message-time">' + msg.time_formatted + '</span>' +
                    '</div>' +
                    '</div>';
            });
            
            $wrapper.html(html);
        },
        
        sendMessage: function() {
            var $input = $('#messageInput');
            var message = $input.val().trim();
            
            if (!message || !this.currentChatUser) {
                return;
            }
            
            // Optimistic UI update
            var tempId = 'temp-' + Date.now();
            this.addMessageToChat(message, true, tempId);
            this.scrollToBottom();
            $input.val('');
            
            // Hide "no messages" if present
            $('#noMessages').remove();
            
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_send',
                    nonce: simpleChat.nonce,
                    receiver_id: this.currentChatUser,
                    message: message
                },
                success: function(response) {
                    if (response.success) {
                        // Deduplication logic:
                        // If the poller already brought the message (which has the real ID),
                        // we should remove our temp message.
                        // If not, we update our temp message ID to the real one.
                        
                        var realId = response.data.message_id;
                        var $tempMsg = $('.message[data-message-id="' + tempId + '"]');
                        
                        if ($('.message[data-message-id="' + realId + '"]').length > 0) {
                            // Real message already exists (from poller), remove temp
                            $tempMsg.remove();
                        } else {
                            // Update temp message to real ID
                            $tempMsg.attr('data-message-id', realId);
                        }
                    } else {
                        // Handle error (maybe add a retry button)
                        alert('Erro ao enviar mensagem');
                        $('.message[data-message-id="' + tempId + '"]').addClass('error');
                    }
                }
            });
        },
        
        addMessageToChat: function(message, isSent, messageId) {
            var $wrapper = $('#messagesWrapper');
            var className = isSent ? 'sent' : 'received';
            var time = new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
            
            var html = '<div class="message ' + className + '" data-message-id="' + (messageId || 0) + '">' +
                '<div class="message-bubble">' +
                this.escapeHtml(message) +
                '<span class="message-time">' + time + '</span>' +
                '</div>' +
                '</div>';
            
            $wrapper.append(html);
        },
        
        checkNewMessages: function() {
            if (!this.currentChatUser) return;
            
            var $messages = $('.message');
            var lastId = 0;
            
            // Find the last actual message ID (ignore temp ones)
            $messages.each(function() {
                var id = $(this).data('message-id');
                if (id && typeof id === 'number') {
                    lastId = Math.max(lastId, id);
                }
            });
            
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_get',
                    nonce: simpleChat.nonce,
                    other_user_id: this.currentChatUser,
                    last_message_id: lastId
                },
                success: function(response) {
                    if (response.success && response.data.messages.length) {
                        SimpleChat.renderNewMessages(response.data.messages);
                    }
                }
            });
        },
        
        renderNewMessages: function(messages) {
            var $wrapper = $('#messagesWrapper');
            var shouldScroll = this.isScrolledToBottom();
            
            // Remove "no messages" placeholder
            $('#noMessages').remove();
            
            messages.forEach(function(msg) {
                // Check if message already exists (deduplication)
                if ($('.message[data-message-id="' + msg.id + '"]').length > 0) return;
                
                var className = msg.is_me ? 'sent' : 'received';
                var html = '<div class="message ' + className + '" data-message-id="' + msg.id + '">' +
                    '<div class="message-bubble">' +
                    SimpleChat.escapeHtml(msg.message) +
                    '<span class="message-time">' + msg.time_formatted + '</span>' +
                    '</div>' +
                    '</div>';
                
                $wrapper.append(html);
            });
            
            if (shouldScroll) {
                SimpleChat.scrollToBottom();
            }
        },
        
        updateStatus: function(status) {
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_update_status',
                    nonce: simpleChat.nonce,
                    status: status
                }
            });
            
            // Update UI indicator locally
            var colorMap = {
                'online': '#10B981',
                'away': '#F59E0B',
                'busy': '#EF4444',
                'offline': '#6B7280'
            };
            
            $('#currentUserStatus').css('background-color', colorMap[status]);
            $('#currentStatusText').text(simpleChat.strings[status]);
        },
        
        setTyping: function(isTyping) {
            if (this.isTyping === isTyping || !this.currentChatUser) return;
            
            this.isTyping = isTyping;
            
            $.ajax({
                url: simpleChat.ajax_url,
                type: 'POST',
                data: {
                    action: 'simple_chat_update_status',
                    nonce: simpleChat.nonce,
                    status: 'online', // Keep online while typing
                    is_typing: isTyping ? 1 : 0
                }
            });
        },
        
        scrollToBottom: function() {
            var $container = $('#messagesContainer');
            $container.scrollTop($container[0].scrollHeight);
        },
        
        isScrolledToBottom: function() {
            var $container = $('#messagesContainer');
            var el = $container[0];
            return (el.scrollHeight - el.scrollTop - el.clientHeight) < 100;
        },
        
        escapeHtml: function(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
        },
        
        // Placeholder features
        openSettings: function() {
            alert('Configurações em breve!');
        },
        
        clearConversation: function() {
            if (!this.currentChatUser) return;
            
            if (confirm('Tem certeza? Isso apagará todo o histórico da conversa.')) {
                $.ajax({
                    url: simpleChat.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'simple_chat_clear',
                        nonce: simpleChat.nonce,
                        other_user_id: this.currentChatUser
                    },
                    success: function(response) {
                        if (response.success) {
                            $('#messagesWrapper').html('<div class="no-messages" id="noMessages"><p>Conversa limpa.</p></div>');
                        } else {
                            alert('Erro ao limpar conversa.');
                        }
                    }
                });
            }
        },
        
        toggleEmojiPicker: function() {
            console.log('Emoji picker triggered');
        },
        
        attachFile: function() {
            console.log('File attachment triggered');
        },
        
        recordAudio: function() {
            console.log('Audio recording triggered');
        },
        
        showUserInfo: function() {
            console.log('User info triggered');
        }
    };
    
    // Initialize
    $(document).ready(function() {
        SimpleChat.init();
    });
    
    // Expose global
    window.SimpleChat = SimpleChat;
    
})(jQuery);