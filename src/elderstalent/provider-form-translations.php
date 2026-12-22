<?php

namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class ProviderFormTranslations
{
    public static function boot()
    {
        add_action('user_new_form', array(__CLASS__,'new_user_form'));
        add_action('tutor_add_new_instructor_form_fields_after', array(__CLASS__,'tutor_instructor_form'));
        add_action('user_register', array(__CLASS__,'created'), 100);
    }
    public static function can_preview()
    {
        return current_user_can('create_users');
    }
    public static function new_user_form()
    {
        if (!self::can_preview()) {
            return;
        }
        echo '<h2>Public profile source</h2><p><label>Organization name <input name="et_provider_name" type="text"></label></p><p><label>Biography <textarea name="et_provider_bio"></textarea></label></p>';
        self::render(0, array('title' => '[name="et_provider_name"]','content' => '[name="et_provider_bio"]'));
    }
    public static function tutor_instructor_form()
    {
        // This hook is inside both Tutor's Add Instructor modal and legacy page.
        // Tutor serializes these fields with its native instructor creation AJAX.
        if (!current_user_can('manage_options') || !self::can_preview()) {
            return;
        }
        self::render(0, array('content' => '[name="tutor_profile_bio"]'));
    }
    public static function render($id = 0, $map = array('content' => '[name="instructor_bio"]'))
    {
        if ($id ? !current_user_can('edit_user', $id) : !self::can_preview()) {
            return;
        }
        Admin::enqueue();
        wp_print_styles('et-pll-editor');
        echo '<details class="et-content-form-translations"><summary>Public profile translations</summary>';
        Admin::editor('provider-form', $id, '', null, true, array('mode' => 'daily','labels' => array_intersect_key(array('title' => 'Organization name','content' => 'Biography'), $map),'map' => $map,'data' => $id ? self::data($id) : array(),'data_name' => 'et_provider_translations','nonce' => wp_create_nonce('et_provider_'.$id)));
        echo '<input type="hidden" name="et_provider_nonce" value="'.esc_attr(wp_create_nonce('et_provider_'.$id)).'"></details>';
    }
    private static function data($id)
    {
        $data = array();
        foreach (Translations::locales() as $language => $label) {
            if ('en' !== $language) {
                $data[$language] = Translations::read('user', $id, $language);
            }
        }return $data;
    }
    public static function save($id, $origin = 0)
    {
        if ($origin ? !current_user_can('edit_user', $id) : !self::can_preview()) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['et_provider_nonce'] ?? '')), 'et_provider_'.$origin)) {
            return;
        }
        $raw = $_POST['et_provider_translations'] ?? '';
        if (!is_string($raw) || strlen($raw) > 1000000) {
            return;
        }
        $data = json_decode(wp_unslash($raw), true);
        if (!Publication::valid($data)) {
            return;
        }
        foreach ($data as &$fields) {
            $fields = array_intersect_key($fields, array('title' => true,'content' => true,'meta' => true));
        }unset($fields);
        Translations::save('user', $id, $data);
    }
    public static function created($id)
    {
        if (!self::can_preview()) {
            return;
        }
        foreach (array('et_provider_name' => 'organization_name','et_provider_bio' => 'description') as $input => $key) {
            if (isset($_POST[$input]) && is_string($_POST[$input])) {
                update_user_meta($id, $key, sanitize_textarea_field(wp_unslash($_POST[$input])));
            }
        }
        self::save($id);
    }
}
