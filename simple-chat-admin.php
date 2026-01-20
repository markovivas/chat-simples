<?php
/**
 * Painel de Administração do Simple WP Chat
 */

// Evitar acesso direto
if (!defined('ABSPATH')) {
    exit;
}

class Simple_Chat_Admin {
    
    private $settings_page = 'simple-chat-settings';
    
    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_settings_link']);
        
        // Coluna personalizada na lista de usuários
        add_filter('manage_users_columns', [$this, 'add_user_chat_column']);
        add_filter('manage_users_custom_column', [$this, 'show_user_chat_status'], 10, 3);
        
        // Widget no dashboard
        add_action('wp_dashboard_setup', [$this, 'add_dashboard_widget']);
        
        // Menu rápido de chat na barra de admin
        add_action('admin_bar_menu', [$this, 'add_admin_chat_menu'], 999);
    }
    
    /**
     * Adicionar menu de administração
     */
    public function add_admin_menu() {
        add_menu_page(
            'Simple Chat',
            'Simple Chat',
            'manage_options',
            $this->settings_page,
            [$this, 'render_settings_page'],
            'dashicons-format-chat',
            80
        );
        
        add_submenu_page(
            $this->settings_page,
            'Configurações',
            'Configurações',
            'manage_options',
            $this->settings_page,
            [$this, 'render_settings_page']
        );
        
        add_submenu_page(
            $this->settings_page,
            'Estatísticas',
            'Estatísticas',
            'manage_options',
            'simple-chat-stats',
            [$this, 'render_stats_page']
        );
        
        add_submenu_page(
            $this->settings_page,
            'Moderação',
            'Moderação',
            'manage_options',
            'simple-chat-mod',
            [$this, 'render_mod_page']
        );
    }
    
    /**
     * Página de configurações
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Você não tem permissão para acessar esta página.'));
        }
        
        ?>
        <div class="wrap simple-chat-admin">
            <h1><span class="dashicons dashicons-format-chat"></span> Configurações do Simple Chat</h1>
            
            <div class="chat-admin-header">
                <div class="chat-admin-stats-cards">
                    <div class="stat-card">
                        <h3>👥 Usuários Online</h3>
                        <p class="stat-number"><?php echo $this->get_online_count(); ?></p>
                    </div>
                    <div class="stat-card">
                        <h3>💬 Mensagens Hoje</h3>
                        <p class="stat-number"><?php echo $this->get_today_messages(); ?></p>
                    </div>
                    <div class="stat-card">
                        <h3>📊 Total Mensagens</h3>
                        <p class="stat-number"><?php echo $this->get_total_messages(); ?></p>
                    </div>
                </div>
            </div>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('simple_chat_settings_group');
                do_settings_sections($this->settings_page);
                submit_button('Salvar Configurações');
                ?>
            </form>
            
            <div class="chat-admin-features">
                <h2>Funcionalidades</h2>
                <div class="features-grid">
                    <div class="feature-card">
                        <span class="dashicons dashicons-admin-users"></span>
                        <h3>Controle de Acesso</h3>
                        <p>Defina quais papéis de usuário podem usar o chat</p>
                    </div>
                    <div class="feature-card">
                        <span class="dashicons dashicons-bell"></span>
                        <h3>Notificações</h3>
                        <p>Configure notificações por email</p>
                    </div>
                    <div class="feature-card">
                        <span class="dashicons dashicons-shield"></span>
                        <h3>Moderação</h3>
                        <p>Filtro de palavras e banimento</p>
                    </div>
                    <div class="feature-card">
                        <span class="dashicons dashicons-admin-appearance"></span>
                        <h3>Personalização</h3>
                        <p>Altere cores e estilos do chat</p>
                    </div>
                </div>
            </div>
            
            <div class="chat-admin-test">
                <h2>Testar Conexão</h2>
                <button type="button" id="testChatConnection" class="button button-primary">
                    Testar Sistema de Chat
                </button>
                <div id="testResult" style="margin-top: 10px;"></div>
            </div>
            
            <div class="chat-admin-shortcode">
                <h2>Como Usar</h2>
                <p>Use o shortcode em qualquer página ou post:</p>
                <code>[simple_chat]</code>
                <p>Ou use o código PHP:</p>
                <code>&lt;?php echo do_shortcode('[simple_chat]'); ?&gt;</code>
            </div>
        </div>
        <?php
    }
    
    /**
     * Página de estatísticas
     */
    public function render_stats_page() {
        global $wpdb;
        
        $table_messages = $wpdb->prefix . 'simple_chat_messages';
        $table_online = $wpdb->prefix . 'simple_chat_online';
        
        // Estatísticas gerais
        $total_messages = $wpdb->get_var("SELECT COUNT(*) FROM $table_messages");
        $today_messages = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_messages WHERE DATE(timestamp) = %s",
            current_time('Y-m-d')
        ));
        $unique_users = $wpdb->get_var(
            "SELECT COUNT(DISTINCT sender_id) FROM $table_messages"
        );
        $avg_messages = $wpdb->get_var(
            "SELECT AVG(daily_count) FROM (
                SELECT COUNT(*) as daily_count, DATE(timestamp) as date 
                FROM $table_messages 
                GROUP BY DATE(timestamp)
            ) as daily_stats"
        );
        
        // Top usuários
        $top_users = $wpdb->get_results(
            "SELECT sender_id, COUNT(*) as message_count 
             FROM $table_messages 
             GROUP BY sender_id 
             ORDER BY message_count DESC 
             LIMIT 10"
        );
        
        // Mensagens por hora do dia
        $hours_data = $wpdb->get_results(
            "SELECT HOUR(timestamp) as hour, COUNT(*) as count 
             FROM $table_messages 
             GROUP BY HOUR(timestamp) 
             ORDER BY hour"
        );
        
        ?>
        <div class="wrap">
            <h1>📊 Estatísticas do Simple Chat</h1>
            
            <div class="stats-overview">
                <div class="stat-box">
                    <h3>Total de Mensagens</h3>
                    <p class="big-number"><?php echo number_format($total_messages); ?></p>
                </div>
                <div class="stat-box">
                    <h3>Mensagens Hoje</h3>
                    <p class="big-number"><?php echo number_format($today_messages); ?></p>
                </div>
                <div class="stat-box">
                    <h3>Usuários Ativos</h3>
                    <p class="big-number"><?php echo number_format($unique_users); ?></p>
                </div>
                <div class="stat-box">
                    <h3>Média Diária</h3>
                    <p class="big-number"><?php echo number_format($avg_messages, 1); ?></p>
                </div>
            </div>
            
            <div class="stats-row">
                <div class="stats-column">
                    <h3>Top 10 Usuários</h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Usuário</th>
                                <th>Mensagens</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_users as $user): 
                                $user_info = get_userdata($user->sender_id);
                            ?>
                            <tr>
                                <td>
                                    <?php if ($user_info): ?>
                                    <?php echo get_avatar($user_info->ID, 32); ?>
                                    <?php echo esc_html($user_info->display_name); ?>
                                    <?php else: ?>
                                    Usuário #<?php echo $user->sender_id; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo number_format($user->message_count); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="stats-column">
                    <h3>Atividade por Hora</h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>Hora</th>
                                <th>Mensagens</th>
                                <th>Gráfico</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($hours_data as $hour): ?>
                            <tr>
                                <td><?php echo sprintf('%02d:00', $hour->hour); ?></td>
                                <td><?php echo number_format($hour->count); ?></td>
                                <td>
                                    <div class="activity-bar" 
                                         style="width: <?php echo min(100, ($hour->count / max(1, max(array_column($hours_data, 'count'))) * 100)); ?>%">
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="stats-export">
                <h3>Exportar Dados</h3>
                <p>Baixe as estatísticas em formato CSV</p>
                <form method="post" action="">
                    <?php wp_nonce_field('export_chat_stats', 'export_nonce'); ?>
                    <input type="hidden" name="action" value="export_chat_stats">
                    <select name="export_type">
                        <option value="messages">Todas as mensagens</option>
                        <option value="users">Dados de usuários</option>
                        <option value="daily">Relatório diário</option>
                    </select>
                    <input type="date" name="start_date">
                    <input type="date" name="end_date">
                    <button type="submit" class="button button-primary">Exportar CSV</button>
                </form>
            </div>
        </div>
        <?php
    }
    
    /**
     * Página de moderação
     */
    public function render_mod_page() {
        global $wpdb;
        $table_messages = $wpdb->prefix . 'simple_chat_messages';
        
        // Processar ações de moderação
        if (isset($_GET['action']) && isset($_GET['message_id']) && wp_verify_nonce($_GET['nonce'], 'mod_action')) {
            $message_id = intval($_GET['message_id']);
            
            switch ($_GET['action']) {
                case 'delete':
                    $wpdb->delete($table_messages, ['id' => $message_id]);
                    echo '<div class="notice notice-success"><p>Mensagem removida.</p></div>';
                    break;
                    
                case 'ban':
                    $message = $wpdb->get_row($wpdb->prepare(
                        "SELECT sender_id FROM $table_messages WHERE id = %d",
                        $message_id
                    ));
                    if ($message) {
                        update_user_meta($message->sender_id, 'simple_chat_banned', true);
                        echo '<div class="notice notice-success"><p>Usuário banido do chat.</p></div>';
                    }
                    break;
            }
        }
        
        // Buscar mensagens reportadas ou recentes
        $recent_messages = $wpdb->get_results(
            "SELECT m.*, u1.display_name as sender_name, u2.display_name as receiver_name 
             FROM $table_messages m
             LEFT JOIN {$wpdb->users} u1 ON m.sender_id = u1.ID
             LEFT JOIN {$wpdb->users} u2 ON m.receiver_id = u2.ID
             ORDER BY m.timestamp DESC 
             LIMIT 50"
        );
        
        // Lista de usuários banidos
        $banned_users = get_users([
            'meta_key' => 'simple_chat_banned',
            'meta_value' => true,
            'fields' => 'ID'
        ]);
        
        ?>
        <div class="wrap">
            <h1>🛡️ Moderação do Simple Chat</h1>
            
            <div class="mod-tabs">
                <h2 class="nav-tab-wrapper">
                    <a href="#recent-messages" class="nav-tab nav-tab-active">Mensagens Recentes</a>
                    <a href="#banned-users" class="nav-tab">Usuários Banidos</a>
                    <a href="#word-filter" class="nav-tab">Filtro de Palavras</a>
                </h2>
                
                <div id="recent-messages" class="tab-content active">
                    <h3>Últimas Mensagens</h3>
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Remetente</th>
                                <th>Destinatário</th>
                                <th>Mensagem</th>
                                <th>Data</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_messages as $msg): ?>
                            <tr>
                                <td><?php echo $msg->id; ?></td>
                                <td>
                                    <?php echo get_avatar($msg->sender_id, 32); ?>
                                    <?php echo esc_html($msg->sender_name ?: 'Usuário #' . $msg->sender_id); ?>
                                </td>
                                <td>
                                    <?php echo get_avatar($msg->receiver_id, 32); ?>
                                    <?php echo esc_html($msg->receiver_name ?: 'Usuário #' . $msg->receiver_id); ?>
                                </td>
                                <td><?php echo esc_html(substr($msg->message, 0, 100)); ?>...</td>
                                <td><?php echo date('d/m/Y H:i', strtotime($msg->timestamp)); ?></td>
                                <td>
                                    <?php 
                                    $nonce = wp_create_nonce('mod_action');
                                    ?>
                                    <a href="<?php echo admin_url('admin.php?page=simple-chat-mod&action=view&message_id=' . $msg->id . '&nonce=' . $nonce); ?>" 
                                       class="button button-small">Ver</a>
                                    <a href="<?php echo admin_url('admin.php?page=simple-chat-mod&action=delete&message_id=' . $msg->id . '&nonce=' . $nonce); ?>" 
                                       class="button button-small button-danger" 
                                       onclick="return confirm('Tem certeza que deseja excluir esta mensagem?');">
                                        Excluir
                                    </a>
                                    <a href="<?php echo admin_url('admin.php?page=simple-chat-mod&action=ban&message_id=' . $msg->id . '&nonce=' . $nonce); ?>" 
                                       class="button button-small button-warning"
                                       onclick="return confirm('Banir este usuário do chat?');">
                                        Banir
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <div id="banned-users" class="tab-content">
                    <h3>Usuários Banidos</h3>
                    <?php if (empty($banned_users)): ?>
                        <p>Nenhum usuário banido.</p>
                    <?php else: ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                                <tr>
                                    <th>Usuário</th>
                                    <th>Email</th>
                                    <th>Data do Banimento</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($banned_users as $user_id): 
                                    $user = get_userdata($user_id);
                                ?>
                                <tr>
                                    <td>
                                        <?php echo get_avatar($user_id, 32); ?>
                                        <?php echo esc_html($user->display_name); ?>
                                    </td>
                                    <td><?php echo esc_html($user->user_email); ?></td>
                                    <td><?php echo get_user_meta($user_id, 'simple_chat_banned_date', true) ?: 'N/A'; ?></td>
                                    <td>
                                        <a href="<?php echo admin_url('admin.php?page=simple-chat-mod&action=unban&user_id=' . $user_id . '&nonce=' . wp_create_nonce('unban_user')); ?>" 
                                           class="button button-small">
                                           Desbanir
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                
                <div id="word-filter" class="tab-content">
                    <h3>Filtro de Palavras</h3>
                    <form method="post" action="options.php">
                        <?php settings_fields('simple_chat_filter_group'); ?>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="banned_words">Palavras Banidas</label>
                                </th>
                                <td>
                                    <textarea name="simple_chat_banned_words" 
                                              id="banned_words" 
                                              rows="5" 
                                              class="large-text"><?php echo get_option('simple_chat_banned_words', ''); ?></textarea>
                                    <p class="description">Uma palavra por linha. Mensagens contendo estas palavras serão bloqueadas.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="filter_action">Ação ao Detectar</label>
                                </th>
                                <td>
                                    <select name="simple_chat_filter_action" id="filter_action">
                                        <option value="block" <?php selected(get_option('simple_chat_filter_action'), 'block'); ?>>Bloquear mensagem</option>
                                        <option value="replace" <?php selected(get_option('simple_chat_filter_action'), 'replace'); ?>>Substituir por ***</option>
                                        <option value="warn" <?php selected(get_option('simple_chat_filter_action'), 'warn'); ?>>Apenas avisar</option>
                                    </select>
                                </td>
                            </tr>
                        </table>
                        <?php submit_button('Salvar Filtro'); ?>
                    </form>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Registrar configurações
     */
    public function register_settings() {
        // Grupo de configurações principais
        register_setting('simple_chat_settings_group', 'simple_chat_enabled');
        register_setting('simple_chat_settings_group', 'simple_chat_roles');
        register_setting('simple_chat_settings_group', 'simple_chat_notifications');
        register_setting('simple_chat_settings_group', 'simple_chat_auto_purge');
        
        // Configurações de aparência
        register_setting('simple_chat_settings_group', 'simple_chat_primary_color');
        register_setting('simple_chat_settings_group', 'simple_chat_bubble_position');
        
        // Configurações de filtro
        register_setting('simple_chat_filter_group', 'simple_chat_banned_words');
        register_setting('simple_chat_filter_group', 'simple_chat_filter_action');
        
        // Seção principal
        add_settings_section(
            'simple_chat_main_section',
            'Configurações Principais',
            [$this, 'render_main_section'],
            $this->settings_page
        );
        
        // Campos da seção principal
        add_settings_field(
            'simple_chat_enabled',
            'Habilitar Chat',
            [$this, 'render_enabled_field'],
            $this->settings_page,
            'simple_chat_main_section'
        );
        
        add_settings_field(
            'simple_chat_roles',
            'Papéis Permitidos',
            [$this, 'render_roles_field'],
            $this->settings_page,
            'simple_chat_main_section'
        );
        
        add_settings_field(
            'simple_chat_notifications',
            'Notificações',
            [$this, 'render_notifications_field'],
            $this->settings_page,
            'simple_chat_main_section'
        );
    }
    
    /**
     * Renderizar seção principal
     */
    public function render_main_section() {
        echo '<p>Configure as opções principais do sistema de chat.</p>';
    }
    
    /**
     * Campo: Habilitar/Desabilitar
     */
    public function render_enabled_field() {
        $enabled = get_option('simple_chat_enabled', '1');
        ?>
        <label>
            <input type="checkbox" name="simple_chat_enabled" value="1" <?php checked($enabled, '1'); ?>>
            Ativar sistema de chat
        </label>
        <?php
    }
    
    /**
     * Campo: Papéis permitidos
     */
    public function render_roles_field() {
        $allowed_roles = get_option('simple_chat_roles', ['subscriber', 'contributor', 'author', 'editor', 'administrator']);
        $roles = wp_roles()->get_names();
        
        foreach ($roles as $role_key => $role_name):
        ?>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" 
                   name="simple_chat_roles[]" 
                   value="<?php echo esc_attr($role_key); ?>"
                   <?php checked(in_array($role_key, (array)$allowed_roles)); ?>>
            <?php echo esc_html(translate_user_role($role_name)); ?>
        </label>
        <?php
        endforeach;
    }
    
    /**
     * Campo: Notificações
     */
    public function render_notifications_field() {
        $notifications = get_option('simple_chat_notifications', ['email', 'sound']);
        ?>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" 
                   name="simple_chat_notifications[]" 
                   value="email"
                   <?php checked(in_array('email', (array)$notifications)); ?>>
            Enviar notificações por email
        </label>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" 
                   name="simple_chat_notifications[]" 
                   value="sound"
                   <?php checked(in_array('sound', (array)$notifications)); ?>>
            Tocar som para novas mensagens
        </label>
        <label style="display: block; margin-bottom: 5px;">
            <input type="checkbox" 
                   name="simple_chat_notifications[]" 
                   value="desktop"
                   <?php checked(in_array('desktop', (array)$notifications)); ?>>
            Notificações desktop (se suportado)
        </label>
        <?php
    }
    
    /**
     * Adicionar coluna na lista de usuários
     */
    public function add_user_chat_column($columns) {
        $columns['chat_status'] = 'Status Chat';
        $columns['chat_messages'] = 'Mensagens';
        return $columns;
    }
    
    /**
     * Mostrar status do chat na coluna
     */
    public function show_user_chat_status($value, $column_name, $user_id) {
        global $wpdb;
        $table_online = $wpdb->prefix . 'simple_chat_online';
        $table_messages = $wpdb->prefix . 'simple_chat_messages';
        
        switch ($column_name) {
            case 'chat_status':
                $status = $wpdb->get_var($wpdb->prepare(
                    "SELECT status FROM $table_online WHERE user_id = %d",
                    $user_id
                ));
                
                if ($status) {
                    $colors = [
                        'online' => '#4CAF50',
                        'away' => '#FFC107',
                        'busy' => '#F44336',
                        'offline' => '#9E9E9E'
                    ];
                    
                    return sprintf(
                        '<span style="color: %s">● %s</span>',
                        $colors[$status] ?? '#9E9E9E',
                        ucfirst($status)
                    );
                }
                return '<span style="color: #9E9E9E">● Offline</span>';
                
            case 'chat_messages':
                $count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $table_messages WHERE sender_id = %d",
                    $user_id
                ));
                
                return number_format($count ?: 0);
        }
        
        return $value;
    }
    
    /**
     * Widget no dashboard
     */
    public function add_dashboard_widget() {
        wp_add_dashboard_widget(
            'simple_chat_stats_widget',
            '📊 Estatísticas do Chat',
            [$this, 'render_dashboard_widget']
        );
    }
    
    /**
     * Renderizar widget do dashboard
     */
    public function render_dashboard_widget() {
        global $wpdb;
        $table_messages = $wpdb->prefix . 'simple_chat_messages';
        $table_online = $wpdb->prefix . 'simple_chat_online';
        
        $online = $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_online WHERE last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)"
        );
        
        $today = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_messages WHERE DATE(timestamp) = %s",
            current_time('Y-m-d')
        ));
        
        ?>
        <div class="chat-dashboard-widget">
            <div class="dashboard-stat">
                <span class="stat-label">Online agora:</span>
                <span class="stat-value"><?php echo $online; ?></span>
            </div>
            <div class="dashboard-stat">
                <span class="stat-label">Mensagens hoje:</span>
                <span class="stat-value"><?php echo $today; ?></span>
            </div>
            
            <div class="dashboard-actions">
                <a href="<?php echo admin_url('admin.php?page=simple-chat-mod'); ?>" class="button button-small">
                    Ver moderação
                </a>
                <a href="<?php echo admin_url('admin.php?page=simple-chat-stats'); ?>" class="button button-small">
                    Ver estatísticas
                </a>
            </div>
            
            <div class="dashboard-quick-links">
                <h4>Links Rápidos:</h4>
                <ul>
                    <li><a href="<?php echo admin_url('admin.php?page=simple-chat-settings'); ?>">Configurações</a></li>
                    <li><a href="<?php echo home_url('/?preview_chat=true'); ?>" target="_blank">Preview do Chat</a></li>
                </ul>
            </div>
        </div>
        
        <style>
        .chat-dashboard-widget .dashboard-stat {
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #eee;
        }
        .stat-label {
            display: block;
            font-size: 12px;
            color: #666;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #2271b1;
        }
        .dashboard-actions {
            margin: 15px 0;
        }
        .dashboard-quick-links ul {
            margin: 0;
            padding-left: 20px;
        }
        </style>
        <?php
    }
    
    /**
     * Menu de chat rápido na barra de admin
     */
    public function add_admin_chat_menu($admin_bar) {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $admin_bar->add_node([
            'id'    => 'chat-admin-quick',
            'title' => '💬 Chat Admin',
            'href'  => '#',
            'meta'  => ['class' => 'chat-admin-menu']
        ]);
        
        $admin_bar->add_node([
            'id'     => 'chat-admin-stats',
            'parent' => 'chat-admin-quick',
            'title'  => '📊 Estatísticas',
            'href'   => admin_url('admin.php?page=simple-chat-stats')
        ]);
        
        $admin_bar->add_node([
            'id'     => 'chat-admin-mod',
            'parent' => 'chat-admin-quick',
            'title'  => '🛡️ Moderação',
            'href'   => admin_url('admin.php?page=simple-chat-mod')
        ]);
        
        $admin_bar->add_node([
            'id'     => 'chat-admin-settings',
            'parent' => 'chat-admin-quick',
            'title'  => '⚙️ Configurações',
            'href'   => admin_url('admin.php?page=simple-chat-settings')
        ]);
    }
    
    /**
     * Adicionar link de configurações na lista de plugins
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=simple-chat-settings') . '">Configurações</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    /**
     * Enfileirar scripts do admin
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'simple-chat') === false) {
            return;
        }
        
        wp_enqueue_style(
            'simple-chat-admin-css',
            plugin_dir_url(__FILE__) . '../assets/css/admin.css',
            [],
            SIMPLE_CHAT_VERSION
        );
        
        wp_enqueue_script(
            'simple-chat-admin-js',
            plugin_dir_url(__FILE__) . '../assets/js/admin.js',
            ['jquery'],
            SIMPLE_CHAT_VERSION,
            true
        );

        wp_localize_script('simple-chat-admin-js', 'simpleChatAdmin', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('simple_chat_nonce')
        ]);
    }
    
    /**
     * Métodos auxiliares para estatísticas
     */
    private function get_online_count() {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_online';
        return $wpdb->get_var(
            "SELECT COUNT(*) FROM $table WHERE last_activity > DATE_SUB(NOW(), INTERVAL 5 MINUTE)"
        );
    }
    
    private function get_today_messages() {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        return $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE DATE(timestamp) = %s",
            current_time('Y-m-d')
        ));
    }
    
    private function get_total_messages() {
        global $wpdb;
        $table = $wpdb->prefix . 'simple_chat_messages';
        return $wpdb->get_var("SELECT COUNT(*) FROM $table");
    }
}

// Inicializar admin
new Simple_Chat_Admin();