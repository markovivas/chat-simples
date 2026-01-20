jQuery(document).ready(function($) {
    // Tab switching for Moderation Page
    $('.nav-tab-wrapper a').on('click', function(e) {
        e.preventDefault();
        
        // Remove active class from all tabs and content
        $('.nav-tab').removeClass('nav-tab-active');
        $('.tab-content').removeClass('active').hide();
        
        // Add active class to clicked tab
        $(this).addClass('nav-tab-active');
        
        // Show target content
        var target = $(this).attr('href');
        $(target).addClass('active').show();
    });

    // Initialize tabs (hide all except active)
    $('.tab-content').hide();
    $('.tab-content.active').show();

    // Test Connection Button
    $('#testChatConnection').on('click', function() {
        var $btn = $(this);
        var $result = $('#testResult');
        
        $btn.prop('disabled', true).text('Testando...');
        $result.hide().removeClass('success error');

        $.ajax({
            url: simpleChatAdmin.ajax_url,
            type: 'POST',
            data: {
                action: 'simple_chat_poll', // Using the poll action to test connectivity
                nonce: simpleChatAdmin.nonce
            },
            success: function(response) {
                if (response.success) {
                    $result.addClass('success').html(
                        '<p>✅ <strong>Conexão estabelecida com sucesso!</strong></p>' +
                        '<p>O servidor respondeu corretamente. O sistema de chat está operacional.</p>'
                    ).show();
                } else {
                    $result.addClass('error').html(
                        '<p>❌ <strong>Erro na conexão.</strong></p>' +
                        '<p>O servidor respondeu, mas indicou um erro: ' + (response.data || 'Erro desconhecido') + '</p>'
                    ).show();
                }
            },
            error: function(xhr, status, error) {
                $result.addClass('error').html(
                    '<p>❌ <strong>Falha na conexão.</strong></p>' +
                    '<p>Status: ' + status + '</p>' +
                    '<p>Erro: ' + error + '</p>'
                ).show();
            },
            complete: function() {
                $btn.prop('disabled', false).text('Testar Sistema de Chat');
            }
        });
    });
});
