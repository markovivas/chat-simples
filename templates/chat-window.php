<?php
/**
 * Template da Janela de Chat
 * 
 * Este template é usado para renderizar a interface do chat
 * Pode ser sobreposto no tema: /your-theme/simple-chat/chat-window.php
 */

// Evitar acesso direto
if (!defined('ABSPATH')) {
    exit;
}

$current_user = wp_get_current_user();
$current_user_id = get_current_user_id();

// Verificar se o usuário está banido
$is_banned = get_user_meta($current_user_id, 'simple_chat_banned', true);
if ($is_banned) {
    ?>
    <div class="simple-chat-banned">
        <div class="banned-message">
            <span class="dashicons dashicons-warning"></span>
            <h3>Você está banido do chat</h3>
            <p>Entre em contato com o administrador para mais informações.</p>
        </div>
    </div>
    <?php
    return;
}

// Verificar se o chat está habilitado
$chat_enabled = get_option('simple_chat_enabled', '1');
if (!$chat_enabled) {
    ?>
    <div class="simple-chat-disabled">
        <div class="disabled-message">
            <span class="dashicons dashicons-admin-plugins"></span>
            <h3>Chat Temporariamente Desativado</h3>
            <p>O sistema de chat está em manutenção. Volte em breve!</p>
        </div>
    </div>
    <?php
    return;
}

// Verificar permissões
$allowed_roles = get_option('simple_chat_roles', ['subscriber', 'contributor', 'author', 'editor', 'administrator']);
$user_roles = $current_user->roles;
$has_access = array_intersect($allowed_roles, $user_roles);

if (empty($has_access) && !current_user_can('manage_options')) {
    ?>
    <div class="simple-chat-no-access">
        <div class="access-message">
            <span class="dashicons dashicons-lock"></span>
            <h3>Acesso Restrito</h3>
            <p>Seu perfil não tem permissão para usar o chat.</p>
        </div>
    </div>
    <?php
    return;
}

// Configurações de aparência
$primary_color = get_option('simple_chat_primary_color', '#667eea');
?>

<div class="simple-chat-window-wrapper" 
     data-user-id="<?php echo esc_attr($current_user_id); ?>"
     data-user-name="<?php echo esc_attr($current_user->display_name); ?>"
     style="--primary-color: <?php echo esc_attr($primary_color); ?>">
    
    <!-- Cabeçalho do Chat -->
    <div class="chat-window-header">
        <div class="header-left">
            <div class="user-info">
                <?php echo get_avatar($current_user_id, 40); ?>
                <div class="user-details">
                    <h4 class="user-name"><?php echo esc_html($current_user->display_name); ?></h4>
                    <div class="user-status">
                        <span class="status-indicator online" id="currentUserStatus"></span>
                        <span class="status-text" id="currentStatusText">Online</span>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="header-right">
            <div class="chat-actions">
                <button class="chat-action-btn" title="Minimizar" onclick="SimpleChat.minimizeWindow()">
                    <span class="dashicons dashicons-minus"></span>
                </button>
                <button class="chat-action-btn" title="Configurações" onclick="SimpleChat.openSettings()">
                    <span class="dashicons dashicons-admin-generic"></span>
                </button>
                <button class="chat-action-btn" title="Fechar" onclick="SimpleChat.closeWindow()">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
        </div>
    </div>
    
    <!-- Corpo do Chat -->
    <div class="chat-window-body">
        
        <!-- Painel de Usuários Online -->
        <div class="chat-sidebar" id="chatSidebar">
            <div class="sidebar-header">
                <h3>👥 Online</h3>
                <div class="online-count">
                    <span id="onlineUsersCount">0</span> online
                </div>
            </div>
            
            <div class="sidebar-search">
                <input type="text" 
                       id="searchUsers" 
                       placeholder="Buscar usuários..." 
                       class="search-input">
            </div>
            
            <div class="users-list" id="usersList">
                <div class="loading-users">
                    <div class="spinner"></div>
                    <p>Carregando usuários...</p>
                </div>
            </div>
            
            <div class="sidebar-footer">
                <div class="status-selector">
                    <label for="userStatus">Status:</label>
                    <select id="userStatus" class="status-dropdown">
                        <option value="online">🟢 Online</option>
                        <option value="away">🟡 Ausente</option>
                        <option value="busy">🔴 Ocupado</option>
                        <option value="offline">⚫ Offline</option>
                    </select>
                </div>
            </div>
        </div>
        
        <!-- Área Principal de Conversas -->
        <div class="chat-main">
            
            <!-- Tela Inicial (sem conversa selecionada) -->
            <div class="chat-welcome" id="chatWelcome">
                <div class="welcome-content">
                    <div class="welcome-icon">💬</div>
                    <h2>Bem-vindo ao Chat!</h2>
                    <p>Selecione um usuário na lista ao lado para começar uma conversa.</p>
                    
                    <div class="welcome-features">
                        <div class="feature">
                            <span class="dashicons dashicons-admin-users"></span>
                            <h4>Usuários Online</h4>
                            <p>Converse em tempo real</p>
                        </div>
                        <div class="feature">
                            <span class="dashicons dashicons-format-chat"></span>
                            <h4>Mensagens Privadas</h4>
                            <p>Conversas seguras</p>
                        </div>
                        <div class="feature">
                            <span class="dashicons dashicons-clock"></span>
                            <h4>Histórico</h4>
                            <p>Acesse conversas antigas</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Área de Conversa Ativa -->
            <div class="active-chat" id="activeChat" style="display: none;">
                
                <!-- Cabeçalho da Conversa -->
                <div class="conversation-header" id="conversationHeader">
                    <button class="back-to-list" onclick="SimpleChat.backToList()">
                        <span class="dashicons dashicons-arrow-left-alt2"></span>
                    </button>
                    
                    <div class="conversation-user" id="conversationUser">
                        <div class="user-avatar-small" id="chatUserAvatar"></div>
                        <div class="user-info-small">
                            <h4 id="chatUserName">Carregando...</h4>
                            <div class="user-status-small">
                                <span class="typing-indicator" id="typingIndicator" style="display: none;">digitando...</span>
                                <span class="last-seen" id="lastSeen"></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="conversation-actions">
                        <button class="chat-action-btn" title="Informações" onclick="SimpleChat.showUserInfo()">
                            <span class="dashicons dashicons-info"></span>
                        </button>
                        <button class="chat-action-btn" title="Limpar conversa" onclick="SimpleChat.clearConversation()">
                            <span class="dashicons dashicons-trash"></span>
                        </button>
                    </div>
                </div>
                
                <!-- Área de Mensagens -->
                <div class="messages-container" id="messagesContainer">
                    <div class="messages-wrapper" id="messagesWrapper">
                        <!-- Mensagens serão carregadas aqui via AJAX -->
                        <div class="no-messages" id="noMessages">
                            <p>Nenhuma mensagem ainda.</p>
                            <p>Seja o primeiro a enviar uma mensagem!</p>
                        </div>
                    </div>
                    
                    <!-- Indicador de Carregamento -->
                    <div class="loading-messages" id="loadingMessages" style="display: none;">
                        <div class="spinner"></div>
                        <p>Carregando mensagens...</p>
                    </div>
                </div>
                
                <!-- Área de Input -->
                <div class="message-input-area" id="messageInputArea">
                    <div class="input-tools">
                        <button class="input-tool" title="Emojis" onclick="SimpleChat.toggleEmojiPicker()">
                            <span class="emoji-icon">😊</span>
                        </button>
                        <button class="input-tool" title="Anexar arquivo" onclick="SimpleChat.attachFile()">
                            <span class="dashicons dashicons-paperclip"></span>
                        </button>
                        <button class="input-tool" title="Gravar áudio" onclick="SimpleChat.recordAudio()">
                            <span class="dashicons dashicons-microphone"></span>
                        </button>
                    </div>
                    
                    <div class="input-wrapper">
                        <textarea class="message-input" 
                                  id="messageInput" 
                                  placeholder="Digite sua mensagem..."
                                  rows="1"></textarea>
                        
                        <div class="input-actions">
                            <button class="send-button" id="sendButton" onclick="SimpleChat.sendMessage()">
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Picker de Emojis -->
                    <div class="emoji-picker" id="emojiPicker" style="display: none;">
                        <div class="emoji-categories">
                            <button class="emoji-category active" data-category="smileys">😊</button>
                            <button class="emoji-category" data-category="people">👋</button>
                            <button class="emoji-category" data-category="nature">🐶</button>
                            <button class="emoji-category" data-category="food">🍕</button>
                        </div>
                        <div class="emoji-grid" id="emojiGrid">
                            <!-- Emojis serão carregados via JavaScript -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Painel de Informações do Usuário -->
        <div class="chat-info-panel" id="infoPanel" style="display: none;">
            <div class="info-header">
                <h3>Informações</h3>
                <button class="close-info" onclick="SimpleChat.closeInfoPanel()">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
            
            <div class="info-content" id="userInfoContent">
                <!-- Informações serão carregadas via AJAX -->
            </div>
        </div>
    </div>
    
    <!-- Notificações -->
    <div class="chat-notifications" id="chatNotifications"></div>
    
    <!-- Modal de Configurações -->
    <div class="chat-modal" id="settingsModal" style="display: none;">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Configurações do Chat</h3>
                <button class="modal-close" onclick="SimpleChat.closeModal()">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
            
            <div class="modal-body">
                <div class="settings-tabs">
                    <div class="settings-tab active" data-tab="notifications">
                        <h4><span class="dashicons dashicons-bell"></span> Notificações</h4>
                        <div class="settings-options">
                            <label class="settings-option">
                                <input type="checkbox" id="notifySound" checked>
                                <span class="checkmark"></span>
                                Som para novas mensagens
                            </label>
                            <label class="settings-option">
                                <input type="checkbox" id="notifyDesktop" checked>
                                <span class="checkmark"></span>
                                Notificações desktop
                            </label>
                            <label class="settings-option">
                                <input type="checkbox" id="notifyEmail">
                                <span class="checkmark"></span>
                                Notificações por email
                            </label>
                        </div>
                    </div>
                    
                    <div class="settings-tab" data-tab="appearance">
                        <h4><span class="dashicons dashicons-admin-appearance"></span> Aparência</h4>
                        <div class="settings-options">
                            <div class="settings-group">
                                <label>Tema:</label>
                                <select id="chatTheme">
                                    <option value="light">Claro</option>
                                    <option value="dark">Escuro</option>
                                    <option value="auto">Automático</option>
                                </select>
                            </div>
                            <div class="settings-group">
                                <label>Tamanho da fonte:</label>
                                <select id="fontSize">
                                    <option value="small">Pequeno</option>
                                    <option value="medium" selected>Médio</option>
                                    <option value="large">Grande</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="settings-tab" data-tab="privacy">
                        <h4><span class="dashicons dashicons-shield"></span> Privacidade</h4>
                        <div class="settings-options">
                            <label class="settings-option">
                                <input type="checkbox" id="showOnlineStatus" checked>
                                <span class="checkmark"></span>
                                Mostrar meu status online
                            </label>
                            <label class="settings-option">
                                <input type="checkbox" id="showLastSeen" checked>
                                <span class="checkmark"></span>
                                Mostrar última vez online
                            </label>
                            <label class="settings-option">
                                <input type="checkbox" id="allowFriendRequests" checked>
                                <span class="checkmark"></span>
                                Permitir solicitações de amizade
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="modal-footer">
                <button class="button button-primary" onclick="SimpleChat.saveSettings()">Salvar</button>
                <button class="button button-secondary" onclick="SimpleChat.closeModal()">Cancelar</button>
            </div>
        </div>
    </div>
</div>

<!-- Template para Usuário Online -->
<script type="text/template" id="userTemplate">
    <div class="user-item" data-user-id="{{ID}}" onclick="SimpleChat.selectUser({{ID}})">
        <div class="user-avatar">
            <img src="{{avatar}}" alt="{{display_name}}">
            <span class="status-badge {{status}}"></span>
        </div>
        <div class="user-details">
            <h4 class="user-name">{{display_name}}</h4>
            <p class="user-status-text">{{status_text}}</p>
        </div>
        <div class="user-actions">
            {{#unread}}
            <span class="unread-badge">{{unread}}</span>
            {{/unread}}
        </div>
    </div>
</script>

<!-- Template para Mensagem -->
<script type="text/template" id="messageTemplate">
    <div class="message {{message_class}}" data-message-id="{{id}}" data-sender-id="{{sender_id}}">
        <div class="message-content">
            {{#show_avatar}}
            <div class="message-avatar">
                <img src="{{avatar}}" alt="{{sender_name}}">
            </div>
            {{/show_avatar}}
            
            <div class="message-bubble">
                <div class="message-text">{{{message}}}</div>
                <div class="message-meta">
                    <span class="message-time">{{time}}</span>
                    {{#is_me}}
                    <span class="message-status {{status}}"></span>
                    {{/is_me}}
                </div>
            </div>
        </div>
    </div>
</script>

<!-- Template para Informações do Usuário -->
<script type="text/template" id="userInfoTemplate">
    <div class="user-profile">
        <div class="profile-header">
            <img src="{{avatar}}" class="profile-avatar" alt="{{display_name}}">
            <h3>{{display_name}}</h3>
            <p class="profile-role">{{role}}</p>
        </div>
        
        <div class="profile-stats">
            <div class="stat">
                <span class="stat-number">{{messages_count}}</span>
                <span class="stat-label">Mensagens</span>
            </div>
            <div class="stat">
                <span class="stat-number">{{friends_count}}</span>
                <span class="stat-label">Amigos</span>
            </div>
            <div class="stat">
                <span class="stat-number">{{online_count}}</span>
                <span class="stat-label">Online</span>
            </div>
        </div>
        
        <div class="profile-info">
            <h4>Informações</h4>
            <ul class="info-list">
                <li>
                    <span class="info-label">Status:</span>
                    <span class="info-value status-{{status}}">{{status_text}}</span>
                </li>
                <li>
                    <span class="info-label">Última vez online:</span>
                    <span class="info-value">{{last_seen}}</span>
                </li>
                <li>
                    <span class="info-label">Membro desde:</span>
                    <span class="info-value">{{member_since}}</span>
                </li>
            </ul>
        </div>
        
        <div class="profile-actions">
            <button class="button button-primary" onclick="SimpleChat.startChat({{ID}})">Enviar Mensagem</button>
            <button class="button button-secondary" onclick="SimpleChat.addFriend({{ID}})">Adicionar Amigo</button>
        </div>
    </div>
</script>

<!-- Template para Notificação -->
<script type="text/template" id="notificationTemplate">
    <div class="notification {{type}}">
        <div class="notification-icon">
            {{#icon}}<span class="dashicons dashicons-{{icon}}"></span>{{/icon}}
        </div>
        <div class="notification-content">
            <h4 class="notification-title">{{title}}</h4>
            <p class="notification-message">{{message}}</p>
        </div>
        <button class="notification-close" onclick="this.parentElement.remove()">&times;</button>
    </div>
</script>
