<?php
/*
Plugin Name: Salon Filter Pro Fixed
Description: AJAX WooCommerce filter with brands, attributes, dynamic price slider, live search, sticky sidebar.
Version: 7.2
Author: Domonique Dantu
*/

if (!defined('ABSPATH')) exit;

class Salon_Filter_Pro_Fixed {

    private $per_page = 12;

    public function __construct() {
        add_shortcode('salon_filter', [$this,'render']);
        add_action('wp_ajax_salon_filter', [$this,'ajax']);
        add_action('wp_ajax_nopriv_salon_filter', [$this,'ajax']);
        add_action('wp_footer', [$this,'assets']);
    }

    // ======== Helpers ========
    private function get_all_filtered_ids($search = '', $filters = [], $price = 0) {
        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            's'              => $search,
            'tax_query'      => ['relation' => 'AND'],
            'meta_query'     => ['relation' => 'AND']
        ];

        if (!empty($filters)) {
            foreach ($filters as $tax => $terms) {
                if (empty($terms)) continue;
                $args['tax_query'][] = [
                    'taxonomy' => $tax,
                    'field'    => 'slug',
                    'terms'    => (array)$terms,
                ];
            }
        }

        if ($price > 0) {
            $args['meta_query'][] = [
                'key'     => '_price',
                'value'   => $price,
                'compare' => '<=',
                'type'    => 'NUMERIC'
            ];
        }

        return get_posts($args);
    }

    private function get_price_bounds($ids) {
        global $wpdb;
        if (empty($ids)) return ['min' => 0, 'max' => 5000];

        $id_list = implode(',', array_map('intval', $ids));
        
        // Target '_price' which WC uses for the active price (sale or regular)
        $sql = "SELECT MIN(CAST(meta_value AS DECIMAL)) as min_p, MAX(CAST(meta_value AS DECIMAL)) as max_p 
                FROM {$wpdb->postmeta} WHERE post_id IN ($id_list) AND meta_key = '_price' AND meta_value != ''";
        
        $row = $wpdb->get_row($sql);
        return [
            'min' => floor($row->min_p ?? 0), 
            'max' => ceil($row->max_p ?? 5000)
        ];
    }

    private function render_facets($ids, $current_filters = []) {
        if (empty($ids)) return '<p>No available filters for these results.</p>';
        $html = '';

        // 1. Brands - Updated to 'product_brand'
        $brand_tax = 'product_brand'; 
        if (taxonomy_exists($brand_tax)) {
            $terms = wp_get_object_terms($ids, $brand_tax, ['hide_empty' => true, 'orderby' => 'name']);
            if (!is_wp_error($terms) && !empty($terms)) {
                $html .= '<div class="facet"><h4>Brands</h4>';
                foreach ($terms as $t) {
                    $checked = (isset($current_filters[$brand_tax]) && in_array($t->slug, (array)$current_filters[$brand_tax])) ? 'checked' : '';
                    $html .= "<label><input type='checkbox' class='salon-check' data-tax='{$brand_tax}' value='{$t->slug}' {$checked}> {$t->name}</label>";
                }
                $html .= '</div>';
            }
        }

        // 2. Dynamic Attributes (Filtered to current products only)
        foreach (wc_get_attribute_taxonomies() as $attr) {
            $tax = wc_attribute_taxonomy_name($attr->attribute_name);
            if (!taxonomy_exists($tax)) continue;
            
            $terms = wp_get_object_terms($ids, $tax, ['hide_empty' => true, 'orderby' => 'name']);
            if (empty($terms) || is_wp_error($terms)) continue;

            $html .= "<div class='facet'><h4>{$attr->attribute_label}</h4>";
            foreach ($terms as $t) {
                $checked = (isset($current_filters[$tax]) && in_array($t->slug, (array)$current_filters[$tax])) ? 'checked' : '';
                $html .= "<label><input type='checkbox' class='salon-check' data-tax='{$tax}' value='{$t->slug}' {$checked}> {$t->name}</label>";
            }
            $html .= '</div>';
        }
        return $html ?: '<p>No attributes found.</p>';
    }

    // ======== Shortcode ========
    public function render() {
        if (!class_exists('WooCommerce')) return 'WooCommerce required';
        $search = sanitize_text_field($_GET['s'] ?? '');
        $all_ids = $this->get_all_filtered_ids($search);
        $bounds = $this->get_price_bounds($all_ids);

        ob_start(); ?>
        <div id="salon-shop-container" style="display:flex; gap:30px;">
            <aside id="salon-sidebar" style="width:280px; position:sticky; top:120px; max-height:85vh; overflow-y:auto; background:#fff; border:1px solid #ddd; padding:20px; border-radius:5px;">
                <h3 style="margin-top:0;">Filters</h3>
                <input type="hidden" id="salon-search" value="<?php echo esc_attr($search); ?>">

                <div class="facet">
                    <h4>Price Range</h4>
                    <input type="range" id="salon-price" min="<?php echo $bounds['min']; ?>" max="<?php echo $bounds['max']; ?>" value="<?php echo $bounds['max']; ?>" style="width:100%;">
                    <div style="display:flex; justify-content:space-between; font-size:12px; margin-top:5px;">
                        <span>R<?php echo $bounds['min']; ?></span>
                        <strong>Max: R<span id="salon-price-val"><?php echo $bounds['max']; ?></span></strong>
                    </div>
                </div>

                <div id="salon-facets">
                    <?php echo $this->render_facets($all_ids); ?>
                </div>
            </aside>

            <main id="salon-grid" style="flex:1; position:relative; min-height:500px;">
                <div id="salon-loader" style="display:none; position:absolute; inset:0; background:rgba(255,255,255,0.8); z-index:99; align-items:center; justify-content:center;">
                    <strong>Updating...</strong>
                </div>

                <h3 id="salon-title" <?php echo empty($search) ? 'style="display:none"' : ''; ?>>
                    Search: "<span id="salon-title-term"><?php echo esc_html($search); ?></span>"
                </h3>

                <div id="salon-results">
                    <?php
                    $page_ids = array_slice($all_ids, 0, $this->per_page);
                    if (!empty($page_ids)) {
                        echo do_shortcode('[products ids="' . implode(',', $page_ids) . '" columns="3"]');
                    } else {
                        echo '<p>No products found.</p>';
                    }
                    ?>
                </div>
                
                <div style="text-align:center; margin-top:20px;">
                    <button id="salon-load-more" style="<?php echo (count($all_ids) <= $this->per_page) ? 'display:none;' : ''; ?>">Load More</button>
                </div>
            </main>
        </div>
        <?php
        return ob_get_clean();
    }

    // ======== AJAX ========
    public function ajax() {
        $filters = $_POST['filters'] ?? [];
        $search  = sanitize_text_field($_POST['search'] ?? '');
        $price   = intval($_POST['price'] ?? 0);
        $paged   = max(1, intval($_POST['paged'] ?? 1));

        $all_ids = $this->get_all_filtered_ids($search, $filters, $price);
        $bounds  = $this->get_price_bounds($all_ids);

        // For display: render all items up to current page
        $limit = $paged * $this->per_page;
        $page_ids = array_slice($all_ids, 0, $limit);

        $html = !empty($page_ids) ? do_shortcode('[products ids="'.implode(',',$page_ids).'" columns="3"]') : '<p>No products match these filters.</p>';

        wp_send_json_success([
            'products' => $html,
            'facets'   => $this->render_facets($all_ids, $filters),
            'max'      => $bounds['max'],
            'count'    => count($all_ids)
        ]);
    }

    public function assets() { ?>
        <style>
            .facet { margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 15px; }
            .facet label { display: block; font-size: 14px; margin: 5px 0; cursor: pointer; }
            #salon-loader { display: none; }
        </style>
        <script>
        jQuery(function($){
            let paged = 1;

            function update(isLoadMore = false){
                if(!isLoadMore) paged = 1;
                
                let filters = {};
                $('.salon-check:checked').each(function(){
                    let t = $(this).data('tax');
                    filters[t] = filters[t] || [];
                    filters[t].push($(this).val());
                });

                $('#salon-loader').css('display', 'flex');

                $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
                    action: 'salon_filter',
                    filters: filters,
                    search: $('#salon-search').val(),
                    price: $('#salon-price').val(),
                    paged: paged
                }, function(res){
                    if(res.success){
                        $('#salon-results').html(res.data.products);
                        $('#salon-facets').html(res.data.facets);
                        
                        // Sync price slider max if it changes
                        $('#salon-price').attr('max', res.data.max);
                        
                        if(res.data.count > (paged * <?php echo $this->per_page; ?>)) {
                            $('#salon-load-more').show();
                        } else {
                            $('#salon-load-more').hide();
                        }
                    }
                    $('#salon-loader').hide();
                });
            }

            $(document).on('input', '#salon-price', function(){
                $('#salon-price-val').text(this.value);
            });

            $(document).on('change', '#salon-price', function(){ update(); });
            $(document).on('change', '.salon-check', function(){ update(); });
            $(document).on('click', '#salon-load-more', function(){ paged++; update(true); });

            // Live Search Integration
            $(document).on('input', 'input[name="s"]', function(){
                let v = $(this).val();
                $('#salon-search').val(v);
                $('#salon-title').toggle(v !== '').find('#salon-title-term').text(v);
                update();
            });
        });
        </script>
    <?php }
}

new Salon_Filter_Pro_Fixed();