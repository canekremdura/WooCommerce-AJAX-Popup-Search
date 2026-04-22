<?php
/*
Plugin Name: AJAX Popup Product Search
Description: Shortcode ile header ikonlu, animasyonlu popup WooCommerce AJAX arama (isim + fiyat + görsel).
Version: 1.7
Author: Can Dura
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// ===== CSS & JS =====
add_action('wp_enqueue_scripts', function() {

    // Use built-in WordPress Dashicons instead of external Font Awesome
    wp_enqueue_style('dashicons');

    wp_add_inline_style('dashicons', "

        /* === İKON === */
        #popup-search-trigger {
            font-size: 20px;
            cursor: pointer;
            color: #303030;
            display: inline-flex;
            align-items: center;
        }
        #popup-search-trigger:hover {
            color: #111;
        }

        /* === OVERLAY === */
        #popup-search-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: none; /* Başlangıçta gizli */
            background: rgba(0,0,0,0.45);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 999999;
            justify-content: center;
            align-items: center;
        }

        #popup-search-overlay.active {
            display: flex !important; /* Popup açılınca göster */
        }

        /* === ANİMASYON === */
        #popup-search-box {
            width: 90%;
            max-width: 550px;
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            position: relative;

            transform: scale(0.7);
            opacity: 0;
            transition: 0.25s ease;

            box-sizing: border-box;
        }
        
        /* === CLOSE İKONU === */
        #popup-search-close {
            position: absolute;
            top: 15px;
            right: 15px;
            font-size: 24px;
            color: #666;
            cursor: pointer;
            line-height: 1;
            transition: 0.2s;
        }
        
        #popup-search-close:hover {
            color: #000;
            transform: rotate(90deg);
        }

        #popup-search-close {
            font-size: 24px;
            font-weight: bold;
        }

        #popup-search-overlay.active #popup-search-box {
            transform: scale(1);
            opacity: 1;
        }

        /* === INPUT === */
        #popup-search-input {
            width: 100%;
            padding: 14px;
            font-size: 16px;
            border: 1px solid #ccc;
            border-radius: 6px;
            color: #303030;
        }

        /* === AJAX RESULTS === */
        #popup-search-results {
            margin-top: 15px;
            color: #303030;
            max-height: 320px;
            overflow-y: auto;
        }

        .popup-search-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
            cursor: pointer;
        }

        .popup-search-item img {
            width: 55px;
            height: 55px;
            border-radius: 6px;
            object-fit: cover;
        }

        .popup-search-title {
            font-weight: 600;
            color: #303030;
        }

        .popup-search-price {
            color: #303030;
        }
    ");

    // Nonce oluştur
    $nonce = wp_create_nonce('popup_ajax_search_nonce');

    wp_add_inline_script('jquery-core', "
jQuery(function($){

    // Popup aç
    $(document).on('click', '#popup-search-trigger', function(){
        $('#popup-search-overlay').fadeIn(150).addClass('active');
        setTimeout(() => $('#popup-search-input').focus(), 200);
    });

    // Overlay tıklanınca kapat
    $(document).on('click', '#popup-search-overlay, #popup-search-close', function(e){
        if(e.target.id === 'popup-search-overlay' || e.target.id === 'popup-search-close' || $(e.target).parent('#popup-search-close').length){
            $('#popup-search-overlay').removeClass('active').fadeOut(150);
            $('#popup-search-input').val('');
            $('#popup-search-results').html('');
        }
    });

    // AJAX arama
    $('#popup-search-input').on('keyup', function(){

        let keyword = $(this).val();

        if (keyword.length < 3) {
            $('#popup-search-results').html('');
            return;
        }

        $.get(
            ajaxurl = '".admin_url("admin-ajax.php")."',
            { action: 'popup_ajax_search', keyword: keyword, nonce: '$nonce' },
            function(data){
                $('#popup-search-results').html(data);
            }
        );
    });

    // Ürüne tıklayınca popup kapanır + input temizlenir
    $(document).on('click', '.popup-search-item', function() {
        $('#popup-search-input').val('');
        $('#popup-search-results').html('');
        $('#popup-search-overlay').removeClass('active').fadeOut(150);
    });

});
    ");
});

// ===== SHORTCODE (SADECE İKON) =====
add_shortcode('popup_search_icon', function() {
    return '<span id="popup-search-trigger"><span class="dashicons dashicons-search"></span></span>';
});

// ===== POPUP HTML FOOTER'A EKLENİYOR =====
add_action('wp_footer', function() {
    echo '
    <div id="popup-search-overlay">
        <div id="popup-search-box">
            <span id="popup-search-close">×</span>
            <input type="text" id="popup-search-input" placeholder="Ürün adı...">
            <div id="popup-search-results"></div>
        </div>
    </div>';
});

// ===== AJAX PHP =====
add_action('wp_ajax_popup_ajax_search', 'popup_ajax_search');
add_action('wp_ajax_nopriv_popup_ajax_search', 'popup_ajax_search');

function popup_ajax_search() {

    // Gerekli kontroller
    if (!isset($_REQUEST['keyword']) || empty($_REQUEST['keyword'])) {
        wp_die();
    }

    if (!isset($_REQUEST['nonce']) || empty($_REQUEST['nonce'])) {
        wp_die('Geçersiz nonce.');
    }

    $keyword = sanitize_text_field(wp_unslash($_REQUEST['keyword']));
    $nonce = sanitize_text_field(wp_unslash($_REQUEST['nonce']));

    // Nonce doğrulaması - hem kullanıcı girişi yapmış hem yapmamış durumda kontrol
    if (!wp_verify_nonce($nonce, 'popup_ajax_search_nonce')) {
        wp_die('Geçersiz nonce.');
    }

    $query = new WP_Query([
        'post_type' => 'product',
        'posts_per_page' => 10,
        's' => $keyword
    ]);

    if ($query->have_posts()) {

        while ($query->have_posts()) {
            $query->the_post();

            $product = wc_get_product(get_the_ID());
            $price   = $product->get_price_html();
            $img     = get_the_post_thumbnail_url(get_the_ID(), 'thumbnail');

            echo "
            <a href='".esc_url(get_permalink())."' class='popup-search-item'>
                <img src='".esc_url($img)."' alt='".esc_attr(get_the_title())."'>
                <div>
                    <div class='popup-search-title'>".esc_html(get_the_title())."</div>
                    <div class='popup-search-price'>".wp_kses_post($price)."</div>
                </div>
            </a>";
        }

    } else {
        echo "<div style='padding:8px 0;color:#303030;'>Ürün bulunamadı.</div>";
    }

    wp_die();
}
