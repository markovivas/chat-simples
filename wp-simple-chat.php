<?php
/**
 * Plugin Name: Simple WP Chat
 * Plugin URI: https://seusite.com
 * Description: Sistema de chat simples estilo MSN para WordPress
 * Version: 1.0.0
 * Author: Seu Nome
 */

// Evitar acesso direto
if (!defined('ABSPATH')) {
    exit;
}

// Constantes
define('SIMPLE_CHAT_VERSION', '1.0.0');
define('SIMPLE_CHAT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SIMPLE_CHAT_PLUGIN_PATH', plugin_dir_path(__FILE__));

// Classe principal do plugin
class Simple_WP_Chat {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        // Shortcode para exibir o chat
        add_shortcode('simple_chat', [$this, 'render_chat_shortcode']);
        
        // Adicionar item no menu do admin bar para usuários logados
        add_action('admin_bar_menu', [$this, 'add_chat_to_admin_bar'], 100);
        
        // Adicionar bubble de chat fixa
        add_action('wp_footer', [$this, 'add_chat_bubble']);
        
        // AJAX handlers
        add_action('wp_ajax_simple_chat_send', [$this, 'ajax_send_message']);
        add_action('wp_ajax_simple_chat_get', [$this, 'ajax_get_messages']);
        add_action('wp_ajax_simple_chat_online', [$this, 'ajax_get_online_users']);
        add_action('wp_ajax_simple_chat_update_status', [$this, 'ajax_update_status']);
        add_action('wp_ajax_simple_chat_clear', [$this, 'ajax_clear_conversation']);
        
        // Enqueue scripts e styles
        add_action('wp_enqueue_scripts', [$this, 'enqueue_scripts']);
        
        // Tabela do banco de dados
        register_activation_hook(__FILE__, [$this, 'create_tables']);
        
        // Limpar usuários offline periodicamente
        add_action('simple_chat_cleanup', [$this, 'clean_offline_users']);
        if (!wp_next_scheduled('simple_chat_cleanup')) {
            wp_schedule_event(time(), 'hourly', 'simple_chat_cleanup');
        }
    }
    
    /**
     * Criar tabelas no banco de dados
     */
    public function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabela de mensagens
        $table_messages = $wpdb->prefix . 'simple_chat_messages';
        $sql_messages = "CREATE TABLE IF NOT EXISTS $table_messages (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            sender_id bigint(20) NOT NULL,
            receiver_id bigint(20) NOT NULL,
            message text NOT NULL,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP,
            status enum('unread','read') DEFAULT 'unread',
            PRIMARY KEY (id),
            KEY sender_id (sender_id),
            KEY receiver_id (receiver_id),
            KEY status (status)
        ) $charset_collate;";
        
        // Tabela de status online
        $table_online = $wpdb->prefix . 'simple_chat_online';
        $sql_online = "CREATE TABLE IF NOT EXISTS $table_online (
            user_id bigint(20) NOT NULL,
            last_activity datetime DEFAULT CURRENT_TIMESTAMP,
            status enum('online','away','busy','offline') DEFAULT 'online',
            is_typing tinyint(1) DEFAULT 0,
            PRIMARY KEY (user_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_messages);
        dbDelta($sql_online);
    }
    
    /**
     * Shortcode para exibir o chat
     */
    public function render_chat_shortcode($atts) {
        $atts = shortcode_atts([
            'show_online' => 'true',
            'height' => '600px',
            'width' => '100%'
        ], $atts);
        
        ob_start();
        
        // Disponibilizar variáveis para o template
        set_query_var('chat_atts', $atts);
        
        $template = SIMPLE_CHAT_PLUGIN_PATH . 'templates/chat-window.php';
        if (file_exists($template)) {
            include $template;
        }
        
        return ob_get_clean();
    }
    
    /**
     * Bubble de chat fixa no canto
     */
    public function add_chat_bubble() {
        if (!is_user_logged_in()) {
            return;
        }
        
        $unread = $this->get_unread_count(get_current_user_id());
        ?>
        <div class="simple-chat-bubble" id="simpleChatBubble">
            <div class="chat-bubble-icon">
                💬
                <?php if ($unread > 0) : ?>
                <span class="unread-badge"><?php echo $unread; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Adicionar chat ao admin bar
     */
    public function add_chat_to_admin_bar($admin_bar) {
        if (!is_user_logged_in() || !is_admin_bar_showing()) {
            return;
        }
        
        $unread = $this->get_unread_count(get_current_user_id());
        $title = 'Chat';
        
        if ($unread > 0) {
            $title .= " <span class='unread-count'>($unread)</span>";
        }
        
        $admin_bar->add_node([
            'id'    => 'simple-chat',
            'title' => $title,
            'href'  => '#',
            'meta'  => [
                'class' => 'simple-chat-admin-bar',
                'onclick' => 'SimpleChat.toggleWindow(); return false;'
            ]
        ]);
    }
    
    /**
     * Contar mensagens não lidas
     */
    private function get_unread_count($user_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        
        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE receiver_id = %d AND status = 'unread'",
            $user_id
        ));
    }
    
    /**
     * AJAX: Enviar mensagem
     */
    public function ajax_send_message() {
        check_ajax_referer('simple_chat_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_die('Unauthorized', 401);
        }
        
        $sender_id = get_current_user_id();
        $receiver_id = intval($_POST['receiver_id']);
        $message = sanitize_textarea_field($_POST['message']);
        
        if (empty($message) || empty($receiver_id)) {
            wp_send_json_error('Dados inválidos');
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        
        $result = $wpdb->insert($table, [
            'sender_id' => $sender_id,
            'receiver_id' => $receiver_id,
            'message' => $message,
            'status' => 'unread'
        ]);
        
        if ($result) {
            // Atualizar atividade do usuário
            $this->update_user_activity($sender_id);
            
            // Enviar notificação por email (opcional)
            if (isset($_POST['send_notification'])) {
                $this->send_notification($receiver_id, $sender_id, $message);
            }
            
            wp_send_json_success([
                'message_id' => $wpdb->insert_id,
                'timestamp' => current_time('mysql')
            ]);
        } else {
            wp_send_json_error('Erro ao enviar mensagem');
        }
    }
    
    /**
     * AJAX: Buscar mensagens
     */
    public function ajax_get_messages() {
        check_ajax_referer('simple_chat_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_die('Unauthorized', 401);
        }
        
        $user_id = get_current_user_id();
        $other_user_id = intval($_POST['other_user_id']);
        $last_message_id = isset($_POST['last_message_id']) ? intval($_POST['last_message_id']) : 0;
        
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        
        // Buscar mensagens
        $messages = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table 
             WHERE ((sender_id = %d AND receiver_id = %d) 
             OR (sender_id = %d AND receiver_id = %d))
             AND id > %d
             ORDER BY timestamp ASC
             LIMIT 50",
            $user_id, $other_user_id, $other_user_id, $user_id, $last_message_id
        ));
        
        // Marcar como lidas
        if (!empty($messages)) {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table SET status = 'read' 
                 WHERE receiver_id = %d AND sender_id = %d AND status = 'unread'",
                $user_id, $other_user_id
            ));
        }
        
        // Formatar resposta
        $formatted_messages = [];
        foreach ($messages as $msg) {
            $formatted_messages[] = [
                'id' => $msg->id,
                'sender_id' => $msg->sender_id,
                'receiver_id' => $msg->receiver_id,
                'message' => stripslashes($msg->message),
                'timestamp' => $msg->timestamp,
                'is_me' => ($msg->sender_id == $user_id),
                'time_formatted' => date('H:i', strtotime($msg->timestamp))
            ];
        }
        
        wp_send_json_success([
            'messages' => $formatted_messages,
            'last_message_id' => !empty($messages) ? end($messages)->id : $last_message_id
        ]);
    }
    
    /**
     * AJAX: Buscar usuários online
     */
    public function ajax_get_online_users() {
        check_ajax_referer('simple_chat_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_die('Unauthorized', 401);
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_online';
        $user_table = $wpdb->prefix . 'users';
        
        // Buscar usuários ativos nos últimos 5 minutos
        $online_users = $wpdb->get_results(
            "SELECT u.ID, u.display_name, u.user_email, o.status, o.last_activity 
             FROM $user_table u
             INNER JOIN $table o ON u.ID = o.user_id
             WHERE o.last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)
             AND u.ID != " . get_current_user_id() . "
             ORDER BY o.last_activity DESC"
        );
        
        // Formatar resposta
        $users_data = [];
        foreach ($online_users as $user) {
            $users_data[] = [
                'ID' => $user->ID,
                'display_name' => $user->display_name,
                'avatar' => get_avatar_url($user->ID, ['size' => 40]),
                'status' => $user->status,
                'last_activity' => $user->last_activity,
                'is_online' => true
            ];
        }
        
        // Atualizar atividade do usuário atual
        $this->update_user_activity(get_current_user_id());
        
        wp_send_json_success([
            'users' => $users_data,
            'total' => count($users_data)
        ]);
    }
    
    /**
     * AJAX: Atualizar status do usuário
     */
    public function ajax_update_status() {
        check_ajax_referer('simple_chat_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_die('Unauthorized', 401);
        }
        
        $user_id = get_current_user_id();
        $status = sanitize_text_field($_POST['status']);
        $is_typing = isset($_POST['is_typing']) ? intval($_POST['is_typing']) : 0;
        
        $this->update_user_activity($user_id, $status, $is_typing);
        
        wp_send_json_success(['updated' => true]);
    }

    /**
     * AJAX: Limpar conversa
     */
    public function ajax_clear_conversation() {
        check_ajax_referer('simple_chat_nonce', 'nonce');
        
        if (!is_user_logged_in()) {
            wp_die('Unauthorized', 401);
        }
        
        $user_id = get_current_user_id();
        $other_user_id = isset($_POST['other_user_id']) ? intval($_POST['other_user_id']) : 0;
        
        if (!$other_user_id) {
            wp_send_json_error('ID do usuário inválido');
        }
        
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        
        // Excluir mensagens entre os dois usuários
        // Nota: Isso exclui permanentemente para ambos (simples)
        $result = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table 
             WHERE (sender_id = %d AND receiver_id = %d) 
             OR (sender_id = %d AND receiver_id = %d)",
            $user_id, $other_user_id, $other_user_id, $user_id
        ));
        
        if ($result !== false) {
            wp_send_json_success('Conversa limpa com sucesso');
        } else {
            wp_send_json_error('Erro ao limpar conversa');
        }
    }
    
    /**
     * Atualizar atividade do usuário
     */
    private function update_user_activity($user_id, $status = 'online', $is_typing = 0) {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_online';
        
        $data = [
            'user_id' => $user_id,
            'last_activity' => current_time('mysql'),
            'status' => $status,
            'is_typing' => $is_typing
        ];
        
        $wpdb->replace($table, $data);
    }
    
    /**
     * Limpar usuários offline
     */
    public function clean_offline_users() {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_online';
        
        $wpdb->query(
            "DELETE FROM $table WHERE last_activity < DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );
    }
    
    /**
     * Enviar notificação por email
     */
    private function send_notification($receiver_id, $sender_id, $message) {
        $receiver = get_userdata($receiver_id);
        $sender = get_userdata($sender_id);
        
        if (!$receiver || !$sender) {
            return;
        }
        
        $subject = sprintf('Nova mensagem de %s', $sender->display_name);
        $body = sprintf(
            "Olá %s,\n\n%s enviou uma nova mensagem para você:\n\n%s\n\nAcesse seu chat: %s",
            $receiver->display_name,
            $sender->display_name,
            $message,
            home_url()
        );
        
        wp_mail($receiver->user_email, $subject, $body);
    }
    
    /**
     * Enfileirar scripts e styles
     */
    public function enqueue_scripts() {
        if (!is_user_logged_in()) {
            return;
        }
        
        // CSS
        wp_enqueue_style(
            'simple-chat-css',
            SIMPLE_CHAT_PLUGIN_URL . 'assets/css/simple-chat.css',
            [],
            SIMPLE_CHAT_VERSION
        );
        
        // JavaScript
        wp_enqueue_script(
            'simple-chat-js',
            SIMPLE_CHAT_PLUGIN_URL . 'assets/js/simple-chat.js',
            ['jquery'],
            SIMPLE_CHAT_VERSION,
            true
        );
        
        // Localizar script
        wp_localize_script('simple-chat-js', 'simpleChat', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('simple_chat_nonce'),
            'current_user' => [
                'id' => get_current_user_id(),
                'name' => wp_get_current_user()->display_name,
                'avatar' => get_avatar_url(get_current_user_id(), ['size' => 40])
            ],
            'strings' => [
                'online' => 'Online',
                'away' => 'Ausente',
                'busy' => 'Ocupado',
                'typing' => 'digitando...',
                'send' => 'Enviar',
                'no_users' => 'Nenhum usuário online'
            ]
        ]);
    }
}

// Inicializar plugin
Simple_WP_Chat::get_instance();