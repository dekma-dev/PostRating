<?php

/*
Plugin Name: Post rating plugin
Description: Shows likes and dislikes.
Version: 1.0
Author: dekma_d
*/

// инициализация таблицы
function spr_create_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'post_ratings';
    
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        post_id mediumint(9) NOT NULL,
        user_ip varchar(100) NOT NULL,
        vote_type tinyint(1) NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

register_activation_hook(__FILE__, 'spr_create_table');

// интерфейс
function spr_add_rating_buttons($content) {
    if (is_single()) {
        global $post;
        /* 
            Присутствует проблема пропусков id постов, 
            т.е. 2 или 3 пост могут иметь id 10 и 13, например,
            связано с особенностью учёта постов самого WP.
            Лечится сторонними плагинами.
        */
        $post_id = $post->ID;
        
        // 1 и 0 лайки и дизлайки соответственно
        $likes = spr_get_votes($post_id, 1);
        $dislikes = spr_get_votes($post_id, 0);
        
        $content .= '<div id="spr-rating">
            <button id="spr-like" data-post_id="' . $post_id . '" data-vote="1">👍 (' . $likes . ')</button>
            <button id="spr-dislike" data-post_id="' . $post_id . '" data-vote="0">👎 (' . $dislikes . ')</button>
        </div>';
    }
    return $content;
}

add_filter('the_content', 'spr_add_rating_buttons');

// обработчик счётчика
function spr_get_votes($post_id, $vote_type) {
    global $wpdb;
    $table_name = $wpdb->prefix . 'post_ratings';
    return $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE post_id = %d AND vote_type = %d", $post_id, $vote_type));
}


// AJAX непосредственно
// учёт голосов авторизованных пользователей
add_action('wp_ajax_spr_vote', 'spr_handle_vote');
// учёт голосов посетителей
add_action('wp_ajax_nopriv_spr_vote', 'spr_handle_vote');
// POST запрос
add_action('wp_enqueue_scripts', 'spr_enqueue_scripts');


// обработчик интерфейса
function spr_handle_vote() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'post_ratings';
    
    $post_id = intval($_POST['post_id']);
    $vote_type = intval($_POST['vote']);
    /*
        Локальный IP для простоты.
        Реализация cookie сложнее и более развёрнута.
        Здесь $_SERVER['REMOTE_ADDR'] выдаёт локальный адрес, имитирующий клиента.
        На проде функция выдаёт публичный IP юзера.
    */
    $user_ip = $_SERVER['REMOTE_ADDR'];
    
    // наличие голоса простой проверкой на существование записи в таблице
    $existing_vote = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE post_id = %d AND user_ip = %s", $post_id, $user_ip));
    
    // если такового нет, создаем запись
    if ($existing_vote == 0) {
        $wpdb->insert($table_name, array(
            'post_id' => $post_id,
            'user_ip' => $user_ip,
            'vote_type' => $vote_type
        ));
        
        // обновляем данные после заполнения, можно оптимизировать, но в данном случае не критично
        $likes = spr_get_votes($post_id, 1);
        $dislikes = spr_get_votes($post_id, 0);
        
        // визуальное отображение юзерам
        wp_send_json_success(array('likes' => $likes, 'dislikes' => $dislikes));
    } else {
        wp_send_json_error(array('message' => 'Вы уже проголосовали!'));
    }
}

// встроенный JS-скрипт
function spr_enqueue_scripts() {
    // немного CSS
    wp_register_style('spr-styles', false);
    wp_enqueue_style('spr-styles');

    wp_enqueue_script('jquery');

    wp_add_inline_style('spr-styles', '
        #spr-rating {
            margin-top: 20px;
        }
        #spr-like, #spr-dislike {
            padding: 10px 20px;
            margin-right: 10px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            border-radius: 5px;
        }
        #spr-like {
            background-color: #4CAF50;
            color: white;
        }
        #spr-like:hover {
            background-color: #45a049;
        }
        #spr-dislike {
            background-color: #f44336;
            color: white;
        }
        #spr-dislike:hover {
            background-color: #da190b;
        }
    ');

    wp_add_inline_script('jquery', '
        jQuery(document).ready(function($) {
            $("#spr-like, #spr-dislike").on("click", function() {
                var button = $(this);
                var post_id = button.data("post_id");
                var vote = button.data("vote");
                
                $.ajax({
                    url: "' . admin_url('admin-ajax.php') . '",
                    type: "POST",
                    data: {
                        action: "spr_vote",
                        post_id: post_id,
                        vote: vote
                    },
                    success: function(response) {
                        if (response.success) {
                            $("#spr-like").text("👍 (" + response.data.likes + ")");
                            $("#spr-dislike").text("👎 (" + response.data.dislikes + ")");
                        } else {
                            alert(response.data.message);
                        }
                    }
                });
            });
        });
    ');
}

// удаление таблицы при деактивации плагина, своего рода garbage collector
function spr_delete_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'post_ratings';
    $wpdb->query("DROP TABLE IF EXISTS $table_name");
}

register_deactivation_hook(__FILE__, 'spr_delete_table');