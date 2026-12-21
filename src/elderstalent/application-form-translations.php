<?php

namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class ApplicationFormTranslations
{
    public static function boot()
    {
        add_action('edit_form_after_editor', array(__CLASS__,'render'));
        add_filter('job_manager_job_application_save_form_data', array(__CLASS__,'save'), 20, 2);
        add_filter('job_application_form_fields', array(__CLASS__,'display'), 20, 2);
    }
    public static function render($post)
    {
        if ('job_application_form' !== $post->post_type || !current_user_can('edit_post', $post->ID)) {
            return;
        }
        Admin::enqueue();
        wp_print_styles('et-pll-editor');
        $fields = get_post_meta($post->ID, '_form_fields', true);
        echo '<details class="et-content-form-translations"><summary>Question and option translations</summary><p>Save the English questions first. Reload to translate newly added questions. English field labels and settings stay available above.</p>';
        wp_nonce_field('et_application_'.$post->ID, 'et_application_nonce');
        if (is_array($fields)) {
            foreach ($fields as $key => $field) {
                if (!is_array($field)) {
                    continue;
                }
                $source = array('title' => $field['label'] ?? '','content' => $field['description'] ?? '','excerpt' => $field['placeholder'] ?? '');
                self::panel($post->ID, $key, 'text', $source, array('title' => 'Question','content' => 'Description','excerpt' => 'Placeholder'));
                foreach ((array)($field['options'] ?? array()) as $option => $text) {
                    if (is_string($text)) {
                        self::panel($post->ID, $key, 'option:'.(string)$option, array('title' => $text), array('title' => 'Option'));
                    }
                }
            }
        }
        echo '</details>';
    }
    private static function panel($id, $key, $part, $source, $labels)
    {
        $token = hash('sha256', (string)$key.'|'.$part.'|'.wp_json_encode($source));
        $saved = get_post_meta($id, '_et_application_translations', true);
        $data = is_array($saved) ? ($saved[$token] ?? array()) : array();
        echo '<details><summary>'.esc_html($source['title'] ?? $part).'</summary>';
        Admin::editor('application-form', $id, '', $source, true, array('mode' => 'saved-fields','labels' => $labels,'data' => $data,'data_name' => 'et_application_translations['.$token.']'));
        echo '</details>';
    }
    public static function save($data, $id)
    {
        if (!current_user_can('edit_post', $id) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['et_application_nonce'] ?? '')), 'et_application_'.$id)) {
            return $data;
        }
        $raw = $_POST['et_application_translations'] ?? array();
        if (!is_array($raw) || strlen(wp_json_encode($raw)) > 2000000) {
            return $data;
        }
        $saved = get_post_meta($id, '_et_application_translations', true);
        if (!is_array($saved)) {
            $saved = array();
        }
        foreach ($raw as $token => $json) {
            if (!preg_match('/^[a-f0-9]{64}$/D', $token) || !is_string($json)) {
                continue;
            }
            $values = json_decode(wp_unslash($json), true);
            if (!Publication::valid($values)) {
                continue;
            }
            foreach ($values as $language => $fields) {
                foreach (array('title','content','excerpt') as $field) {
                    if (isset($fields[$field])) {
                        $saved[$token][$language][$field] = sanitize_textarea_field($fields[$field]);
                    }
                }
            }
        }
        update_post_meta($id, '_et_application_translations', wp_slash($saved));
        return $data;
    }
    public static function display($fields, $id)
    {
        if (is_admin() || !is_array($fields) || !$id) {
            return $fields;
        }
        $locale = Translations::active();
        if ('en' === $locale) {
            return $fields;
        }
        $saved = get_post_meta($id, '_et_application_translations', true);
        if (!is_array($saved)) {
            return $fields;
        }
        foreach ($fields as $key => &$field) {
            $source = array('title' => $field['label'] ?? '','content' => $field['description'] ?? '','excerpt' => $field['placeholder'] ?? '');
            $token = hash('sha256', (string)$key.'|text|'.wp_json_encode($source));
            $target = $saved[$token][$locale] ?? array();
            foreach (array('title' => 'label','content' => 'description','excerpt' => 'placeholder') as $slot => $name) {
                if (is_string($target[$slot] ?? null) && '' !== trim($target[$slot])) {
                    $field[$name] = $target[$slot];
                }
            }
            foreach ((array)($field['options'] ?? array()) as $option => $text) {
                $token = hash('sha256', (string)$key.'|option:'.(string)$option.'|'.wp_json_encode(array('title' => $text)));
                $value = $saved[$token][$locale]['title'] ?? null;
                if (is_string($value) && '' !== trim($value)) {
                    $field['options'][$option] = $value;
                }
            }
        }unset($field);
        return $fields;
    }
}
