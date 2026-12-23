<?php

/** Content translation controls for plugin-managed forms. GPL-3.0-or-later. */

namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class FormTranslations
{
    private const INLINE = array(
     'job_listing' => array('title' => '[name="job_title"]','content' => '[name="job_description"]'),
     'event_listing' => array('title' => '[name="event_title"]','content' => '[name="event_description"]'),
     'event_organizer' => array('title' => '[name="organizer_name"]','content' => '[name="organizer_description"]'),
     'event_venue' => array('title' => '[name="venue_name"]','content' => '[name="venue_description"]'),
     'product' => array('title' => '#pro_title,[name="pro_title"]','excerpt' => '#excerpt,[name="excerpt"]','content' => '#description,[name="description"]'),
     'course-bundle' => array('title' => '[name="title"]','content' => '[name="content"],#course_description'),
     'topic' => array('title' => '[name="bbp_topic_title"]','content' => '[name="bbp_topic_content"]'),
     'reply' => array('content' => '[name="bbp_reply_content"]'),
    );
    private static $new_posts = array();

    public static function boot()
    {
        add_action('rest_api_init', array(__CLASS__,'routes'));
        add_action('tutor_course_builder_footer', array(__CLASS__,'course_builder'));
        add_action('tutor_pro_course_bundle_after_frontend_builder', array(__CLASS__,'bundle_form'));
        add_action('wcfm_product_manager_after_tabs_area', array(__CLASS__,'product_form'), 20, 1);
        add_action('submit_job_form_end', array(__CLASS__,'job_form'));
        add_action('submit_event_form_event_fields_end', array(__CLASS__,'event_form'));
        add_action('wpem_submit_organizer_form_organizer_fields_end', array(__CLASS__,'organizer_form'));
        add_action('submit_venue_form_venue_fields_end', array(__CLASS__,'venue_form'));
        add_action('save_post', array(__CLASS__,'post_saved'), 31, 3);
        add_action('after_wcfm_products_manage_meta_save', array(__CLASS__,'product_saved'), 100, 2);
        add_action('created_term', array(__CLASS__,'vendor_term_saved'), 30, 3);
        add_action('bbp_theme_before_topic_form_submit_wrapper', array(__CLASS__,'topic_form'));
        add_action('bbp_theme_before_reply_form_submit_wrapper', array(__CLASS__,'reply_form'));
    }

    private static function post_type($type)
    {
        return is_string($type) && in_array($type, Translations::all_single_id_types(), true);
    }
    private static function product_taxonomy($taxonomy)
    {
        return is_string($taxonomy) && in_array($taxonomy, Translations::taxonomies(), true) && is_object_in_taxonomy('product', $taxonomy);
    }
    private static function course_id($id)
    {
        $seen = array();
        while ($id && !isset($seen[$id])) {
            $seen[$id] = true;
            $post = get_post($id);
            if (!$post) {
                return 0;
            }
            if ('courses' === $post->post_type) {
                return (int)$post->ID;
            }
            if (!in_array($post->post_type, array('topics','lesson','tutor_quiz','tutor_assignments'), true)) {
                return 0;
            }
            $id = (int)$post->post_parent;
        }
        return 0;
    }
    public static function can_edit($id, $type = '')
    {
        if (!$id || !is_user_logged_in()) {
            return false;
        }
        $post = get_post($id);
        if (!$post || !self::post_type($post->post_type) || ($type && $type !== $post->post_type) || in_array($post->post_status, array('trash','inherit'), true)) {
            return false;
        }
        if (current_user_can('edit_post', $id)) {
            return true;
        }
        switch ($post->post_type) {
            case 'job_listing': return function_exists('job_manager_user_can_edit_job') && job_manager_user_can_edit_job($id);
            case 'event_listing': return function_exists('event_manager_user_can_edit_event') && event_manager_user_can_edit_event($id);
            case 'event_organizer': return function_exists('event_manager_user_can_edit_organizer') && event_manager_user_can_edit_organizer($id);
            case 'event_venue': return function_exists('event_manager_user_can_edit_venue') && event_manager_user_can_edit_venue($id);
            case 'product': return (int)$post->post_author === get_current_user_id() && self::vendor_can_edit();
            case 'course-bundle': return class_exists('TutorPro\\CourseBundle\\Utils') && \TutorPro\CourseBundle\Utils::is_bundle_author($id);
        }
        $course = self::course_id($id);
        return $course && function_exists('tutor_utils') && tutor_utils()->can_user_edit_course(get_current_user_id(), $course);
    }
    private static function can_create($type)
    {
        if (!isset(self::INLINE[$type]) || !is_user_logged_in()) {
            return false;
        }
        $object = get_post_type_object($type);
        if ($object && current_user_can($object->cap->create_posts)) {
            return true;
        }
        if ('product' === $type) {
            return self::vendor_can_edit();
        }
        if ('topic' === $type) {
            return current_user_can('publish_topics');
        }
        if ('reply' === $type) {
            return current_user_can('publish_replies');
        }
        if ('job_listing' === $type) {
            return function_exists('job_manager_user_can_post_job') && job_manager_user_can_post_job();
        }
        if (in_array($type, array('event_listing','event_organizer','event_venue'), true)) {
            return function_exists('event_manager_user_can_post_event') && event_manager_user_can_post_event();
        }
        return false;
    }
    private static function vendor_can_edit()
    {
        return function_exists('wcfm_is_vendor') && wcfm_is_vendor() && (current_user_can('edit_products') || current_user_can('wcfm_vendor')) && apply_filters('wcfm_is_allow_edit_products', true);
    }
    private static function vendor_term_permission($taxonomy)
    {
        if (!self::product_taxonomy($taxonomy) || !is_user_logged_in()) {
            return false;
        }
        $object = get_taxonomy($taxonomy);
        if ($object && current_user_can($object->cap->edit_terms)) {
            return true;
        }
        return self::vendor_can_edit() && apply_filters('wcfm_is_allow_add_taxonomy', true) && ('product_cat' !== $taxonomy || apply_filters('wcfm_is_allow_add_category', true)) && (0 !== strpos($taxonomy, 'pa_') || apply_filters('wcfm_is_allow_add_attribute', true));
    }
    private static function nonce_action($type, $id)
    {
        return 'et_pll_form_'.$type.'_'.(int)$id;
    }
    private static function verify_nonce($nonce, $type, $id)
    {
        return is_string($nonce) && wp_verify_nonce($nonce, self::nonce_action($type, $id));
    }

    public static function can_preview($request)
    {
        $kind = $request['kind'];
        $id = absint($request['id']);
        if ('daily-quiz' === $kind) {
            return current_user_can('manage_options');
        }
        if ('vendor-term' === $kind) {
            $tax = $request['taxonomy'];
            return !$id && self::verify_nonce($request['form_nonce'], $tax, 0) && self::vendor_term_permission($tax);
        }
        if ('post' !== $kind) {
            return false;
        }
        $type = $request['post_type'];
        if ($id) {
            return self::can_edit($id, is_string($type) ? $type : '');
        }
        return is_string($type) && isset(self::INLINE[$type]) && self::verify_nonce($request['form_nonce'], $type, 0) && self::can_create($type);
    }

    private static function request_id($key)
    {
        $value = $_POST[$key] ?? $_GET[$key] ?? 0;
        return is_scalar($value) ? absint($value) : 0;
    }
    public static function job_form()
    {
        $id = self::request_id('job_id');
        if (!$id && class_exists('WP_Job_Manager_Form_Submit_Job')) {
            $id = \WP_Job_Manager_Form_Submit_Job::instance()->get_job_id();
        }
        self::inline('job_listing', $id);
    }
    public static function event_form()
    {
        self::inline('event_listing', self::request_id('event_id'));
    }
    public static function organizer_form()
    {
        self::inline('event_organizer', self::request_id('organizer_id'));
    }
    public static function venue_form()
    {
        self::inline('event_venue', self::request_id('venue_id'));
    }
    public static function topic_form()
    {
        self::inline('topic', function_exists('bbp_is_topic_edit') && bbp_is_topic_edit() ? (int)bbp_get_topic_id() : 0);
    }
    public static function reply_form()
    {
        self::inline('reply', function_exists('bbp_is_reply_edit') && bbp_is_reply_edit() ? (int)bbp_get_reply_id() : 0);
    }
    public static function bundle_form()
    {
        $id = class_exists('TutorPro\\CourseBundle\\Utils') ? (int)\TutorPro\CourseBundle\Utils::get_bundle_id() : self::request_id('bundle-id');
        self::inline('course-bundle', $id);
    }
    public static function product_form($id)
    {
        self::inline('product', (int)$id);
        if (!($id ? self::can_edit((int)$id, 'product') : self::can_create('product'))) {
            return;
        }
        // Clone these inert templates into the vendor's own Add option forms in JS.
        foreach (Translations::taxonomies() as $taxonomy) {
            if (!self::vendor_term_permission($taxonomy)) {
                continue;
            }
            echo '<template class="et-vendor-term-template" data-taxonomy="'.esc_attr($taxonomy).'">';
            Admin::editor('vendor-term', 0, $taxonomy, null, true, array('mode' => 'vendor-term','labels' => array('title' => 'Name'),'map' => array('title' => '.wcfm_new_tax_ele'),'nonce' => wp_create_nonce(self::nonce_action($taxonomy, 0)),'data' => array()));
            echo '</template>';
        }
        // WCFM's comma-separated Tags field has no native Add taxonomy dialog.
        if (self::vendor_term_permission('product_tag')) {
            echo '<details class="et-content-form-translations et-vendor-attribute-form"><summary>Translate and add product tags</summary><p>Create one tag with its translations, then save the product to assign it.</p><p><label>English tag name <input type="text" class="et-attribute-name"></label></p>';
            Admin::editor('vendor-term', 0, 'product_tag', null, true, array('mode' => 'vendor-term','labels' => array('title' => 'Name'),'map' => array('title' => '.et-attribute-name'),'nonce' => wp_create_nonce(self::nonce_action('product_tag', 0)),'data' => array()));
            echo '<button type="button" class="button et-attribute-create">Add translated tag</button> <span class="et-attribute-status" role="status"></span></details>';
        }
        $attributes = array_filter(Translations::taxonomies(), static fn ($taxonomy) => 0 === strpos($taxonomy, 'pa_') && self::vendor_term_permission($taxonomy));
        if ($attributes) {
            echo '<details class="et-content-form-translations"><summary>Translate and add global attribute values</summary><p>Create an option with its translations, then select it in the product attributes.</p>';
            foreach ($attributes as $taxonomy) {
                echo '<details class="et-vendor-attribute-form"><summary>'.esc_html(get_taxonomy($taxonomy)->labels->singular_name).'</summary><p><label>English option name <input type="text" class="et-attribute-name"></label></p>';
                Admin::editor('vendor-term', 0, $taxonomy, null, true, array('mode' => 'vendor-term','labels' => array('title' => 'Name'),'map' => array('title' => '.et-attribute-name'),'nonce' => wp_create_nonce(self::nonce_action($taxonomy, 0)),'data' => array()));
                echo '<button type="button" class="button et-attribute-create">Add translated option</button> <span class="et-attribute-status" role="status"></span></details>';
            }
            echo '</details>';
        }
    }
    private static function inline($type, $id)
    {
        if (!isset(self::INLINE[$type]) || ($id ? !self::can_edit($id, $type) : !self::can_create($type))) {
            return;
        }
        Admin::enqueue();
        wp_print_styles('et-pll-editor');
        $labels = array_intersect_key(array('title' => 'Title','excerpt' => 'Excerpt','content' => 'Content / HTML'), self::INLINE[$type]);
        echo '<details class="et-content-form-translations"><summary>Content translations</summary>';
        Admin::editor('post', $id, '', null, true, array('mode' => 'inline','post_type' => $type,'map' => self::INLINE[$type],'labels' => $labels,'nonce' => wp_create_nonce(self::nonce_action($type, $id)),'data_name' => 'et_pll_form_translations','dirty_name' => 'et_pll_form_dirty'));
        echo '</details>';
    }

    private static function request_data()
    {
        $data = wp_unslash($_POST);
        if (isset($data['wcfm_products_manage_form']) && is_string($data['wcfm_products_manage_form'])) {
            $parsed = array();
            parse_str($data['wcfm_products_manage_form'], $parsed);
            return $parsed;
        }
        if (isset($data['wcfm_products_manage_form']) && is_array($data['wcfm_products_manage_form'])) {
            return $data['wcfm_products_manage_form'];
        }
        return $data;
    }
    private static function submitted($id, $type, $data)
    {
        $id = absint($id);
        if (!isset(self::INLINE[$type]) || empty($data['et_pll_form_dirty']) || ($data['et_pll_form_type'] ?? '') !== $type) {
            return null;
        }
        $origin = $data['et_pll_form_origin'] ?? null;
        $raw = $data['et_pll_form_translations'] ?? null;
        if (!is_scalar($origin) || !is_string($raw) || strlen($raw) > 1000000) {
            return null;
        }
        $origin = absint($origin);
        if (!self::verify_nonce($data['et_pll_form_nonce'] ?? null, $type, $origin)) {
            return null;
        }
        if ($origin && ($origin !== $id || !self::can_edit($id, $type))) {
            return null;
        }
        if (!$origin && (!self::can_create($type) || ($id && !isset(self::$new_posts[$id])))) {
            return null;
        }
        $translations = json_decode($raw, true);
        if (!Publication::valid($translations)) {
            return null;
        }
        foreach ($translations as &$fields) {
            $fields = array_intersect_key($fields, self::INLINE[$type] + array('meta' => true));
        }
        unset($fields);
        return $translations;
    }
    public static function staged($id, $type)
    {
        return self::submitted($id, $type, self::request_data());
    }
    public static function post_saved($id, $post, $update)
    {
        if (!is_user_logged_in() || !isset(self::INLINE[$post->post_type]) || wp_is_post_revision($id) || wp_is_post_autosave($id)) {
            return;
        }
        if (!$update) {
            self::$new_posts[$id] = true;
        }
        // WCFM has its own successful-save hook rather than an intermediate save_post.
        if (isset($_POST['wcfm_products_manage_form'])) {
            return;
        }
        if (!self::can_edit($id, $post->post_type)) {
            return;
        }
        $translations = self::staged($id, $post->post_type);
        if (null !== $translations) {
            Translations::save('post', $id, $translations);
        }
    }
    public static function product_saved($id, $data)
    {
        $id = absint($id);
        if (!self::can_edit($id, 'product')) {
            return;
        }
        $translations = self::staged($id, 'product');
        if (null !== $translations) {
            Translations::save('post', $id, $translations);
        }
    }
    public static function vendor_term_saved($id, $ttid, $taxonomy)
    {
        if (($_POST['action'] ?? '') !== 'wcfm_add_taxonomy_new_term' || !self::vendor_term_permission($taxonomy) || ($_POST['taxonomy'] ?? '') !== $taxonomy) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wcfm_ajax_nonce'] ?? '')), 'wcfm_ajax_nonce') || !self::verify_nonce($_POST['et_pll_term_nonce'] ?? null, $taxonomy, 0)) {
            return;
        }
        $raw = $_POST['et_pll_term_translations'] ?? '';
        if (!is_string($raw) || strlen($raw) > 1000000) {
            return;
        }
        $translations = json_decode(wp_unslash($raw), true);
        if (!Publication::valid($translations)) {
            return;
        }
        foreach ($translations as &$fields) {
            $fields = array_intersect_key($fields, array('title' => true,'meta' => true));
        }
        unset($fields);
        Translations::save('term', $id, $translations);
    }

    public static function routes()
    {
        register_rest_route('et-pll/v1', '/form-translations/(?P<id>\d+)', array('methods' => 'PUT','permission_callback' => function ($request) {
            return self::can_edit(absint($request['id']));
        },'callback' => array(__CLASS__,'save_panel')));
        register_rest_route('et-pll/v1', '/course-translations/(?P<id>\d+)', array('methods' => 'GET','permission_callback' => function ($request) {
            return self::can_edit(absint($request['id']), 'courses');
        },'callback' => array(__CLASS__,'reload_course')));
        register_rest_route('et-pll/v1', '/vendor-term', array('methods' => 'POST','permission_callback' => function ($request) {
            return self::vendor_term_permission($request['taxonomy']) && self::verify_nonce($request['form_nonce'], $request['taxonomy'], 0);
        },'callback' => array(__CLASS__,'create_vendor_term')));
    }
    public static function create_vendor_term($request)
    {
        $taxonomy = $request['taxonomy'];
        $translations = $request['translations'];
        $name = $request['name'];
        if (!self::vendor_term_permission($taxonomy) || !self::verify_nonce($request['form_nonce'], $taxonomy, 0)) {
            return new \WP_Error('et_term_permission', 'You cannot create this option.', array('status' => 403));
        }
        if (!is_string($name) || '' === trim(sanitize_text_field($name)) || !Publication::valid($translations)) {
            return new \WP_Error('et_term_input', 'Enter the option name and valid translations.', array('status' => 400));
        }
        if ('product_tag' === $taxonomy && false !== strpos($name, ',')) {
            return new \WP_Error('et_term_input', 'Enter one tag name without commas.', array('status' => 400));
        }
        $term = wp_insert_term(sanitize_text_field($name), $taxonomy);
        if (is_wp_error($term)) {
            return $term;
        }
        $id = (int)$term['term_id'];
        if (function_exists('wcfm_is_vendor') && wcfm_is_vendor()) {
            update_term_meta($id, '_wcfm_vendor', get_current_user_id());
        }
        foreach ($translations as &$fields) {
            $fields = array_intersect_key($fields, array('title' => true,'meta' => true));
        }unset($fields);
        Translations::save('term', $id, $translations);
        return rest_ensure_response(array('id' => $id,'name' => get_term($id, $taxonomy)->name,'taxonomy' => $taxonomy));
    }
    private static function source($id)
    {
        $post = get_post($id);
        return array('title' => $post->post_title,'excerpt' => $post->post_excerpt,'content' => $post->post_content);
    }
    private static function hash($source)
    {
        return hash('sha256', wp_json_encode($source));
    }
    public static function save_panel($request)
    {
        $id = absint($request['id']);
        $translations = $request['translations'];
        if (!self::can_edit($id)) {
            return new \WP_Error('et_form_permission', 'You cannot edit this content.', array('status' => 403));
        }
        if (!Publication::valid($translations)) {
            return new \WP_Error('et_form_input', 'Invalid translation fields.', array('status' => 400));
        }
        if (!is_string($request['source_hash']) || !hash_equals(self::hash(self::source($id)), $request['source_hash'])) {
            return new \WP_Error('et_form_source_changed', 'English content changed. Refresh the translation panel.', array('status' => 409));
        }
        Translations::save('post', $id, $translations);
        return rest_ensure_response(array('saved' => true,'id' => $id));
    }
    public static function course_builder()
    {
        $id = self::request_id('course_id');
        if (!self::can_edit($id, 'courses')) {
            return;
        }
        Admin::enqueue();
        wp_print_styles('et-pll-editor');
        echo '<details class="et-course-translations" data-course-id="'.esc_attr($id).'"><summary>Content translations</summary><div class="et-course-translation-body"><p>Save the English course and curriculum first. Refresh this list after adding or updating items.</p><button type="button" class="button et-course-refresh">Refresh saved content</button> <span class="et-course-refresh-status" role="status"></span><div class="et-course-items">';
        self::course_items($id);
        echo '</div></div></details>';
    }
    public static function reload_course($request)
    {
        $id = absint($request['id']);
        if (!self::can_edit($id, 'courses')) {
            return new \WP_Error('et_course_permission', 'You cannot edit this course.', array('status' => 403));
        }
        ob_start();
        self::course_items($id);
        return rest_ensure_response(array('html' => ob_get_clean()));
    }
    private static function course_items($id)
    {
        global $wpdb;
        self::saved_post_panel($id);
        $children = $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} parent ON parent.ID=p.post_parent WHERE p.post_type IN ('topics','lesson','tutor_quiz','tutor_assignments') AND p.post_status NOT IN ('trash','auto-draft','inherit') AND (p.post_parent=%d OR parent.post_parent=%d) ORDER BY p.menu_order,p.ID", $id, $id));
        foreach ($children as $child) {
            if (self::course_id((int)$child) === $id && self::can_edit((int)$child)) {
                self::saved_post_panel((int)$child);
            }
        }
    }
    private static function saved_post_panel($id)
    {
        $post = get_post($id);
        $type = $post->post_type;
        $source = self::source($id);
        echo '<details class="et-course-item"><summary>'.esc_html(ucfirst(str_replace('_',' ',$type)).' — '.$post->post_title).'</summary>';
        Admin::editor('post',$id,'',$source,true,array('mode' => 'saved','post_type' => $type,'source_hash' => self::hash($source)));
        if ('tutor_quiz' === $type) {
            QuizStrings::editor($post);
        }
        echo '</details>';
    }
}
