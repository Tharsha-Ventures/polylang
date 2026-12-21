<?php

namespace EldersTalent\Polylang;

defined('ABSPATH') || exit;

final class CommunityForms
{
    public static function boot()
    {
        add_action('bp_after_group_details_creation_step', array(__CLASS__,'group_form'));
        add_action('bp_after_group_details_admin', array(__CLASS__,'group_form'));
        add_action('bp_after_activity_post_form', array(__CLASS__,'activity_form'));
        add_action('groups_group_after_save', array(__CLASS__,'group_saved'));
        add_action('bp_activity_after_save', array(__CLASS__,'activity_saved'));
    }
    public static function allowed($kind, $id)
    {
        if (!is_user_logged_in()) {
            return false;
        }
        if (!$id) {
            return 'bp-group' === $kind ? (function_exists('bp_user_can_create_groups') && bp_user_can_create_groups()) : function_exists('bp_is_active') && bp_is_active('activity');
        }
        if ('bp-group' === $kind) {
            return current_user_can('manage_options') || (function_exists('groups_is_user_admin') && groups_is_user_admin(get_current_user_id(), $id));
        }
        $activity = new \BP_Activity_Activity($id);
        return !empty($activity->id) && !Socialize::is_excluded_activity($activity) && ((int)$activity->user_id === get_current_user_id() || current_user_can('manage_options'));
    }
    private static function render($kind, $id, $map)
    {
        if (!self::allowed($kind, $id)) {
            return;
        }
        Admin::enqueue();
        wp_print_styles('et-pll-editor');
        echo '<details class="et-content-form-translations"><summary>Content translations</summary>';
        Admin::editor($kind, $id, '', null, true, array('mode' => 'inline','post_type' => $kind,'map' => $map,'labels' => array_intersect_key(array('title' => 'Name','content' => 'Description / content'), $map),'nonce' => wp_create_nonce('et_pll_form_'.$kind.'_'.$id),'data_name' => 'et_community_translations','dirty_name' => 'et_community_dirty'));
        echo '</details>';
    }
    public static function group_form()
    {
        $id = function_exists('bp_get_current_group_id') ? (int)bp_get_current_group_id() : 0;
        if (function_exists('bp_is_group_create') && bp_is_group_create()) {
            $id = 0;
        }
        self::render('bp-group', $id, array('title' => '[name="group-name"]','content' => '[name="group-desc"]'));
    }
    public static function activity_form()
    {
        self::render('bp-activity', 0, array('content' => '[name="whats-new"]'));
    }
    private static function save($kind, $id, $owner)
    {
        if ((int)$owner !== get_current_user_id() && !current_user_can('manage_options')) {
            return;
        }
        if (empty($_POST['et_community_dirty']) || ($_POST['et_pll_form_type'] ?? '') !== $kind) {
            return;
        }
        $origin = absint($_POST['et_pll_form_origin'] ?? 0);
        if ($origin && $origin !== $id) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['et_pll_form_nonce'] ?? '')), 'et_pll_form_'.$kind.'_'.$origin)) {
            return;
        }
        $raw = $_POST['et_community_translations'] ?? '';
        if (!is_string($raw) || strlen($raw) > 1000000) {
            return;
        }
        $data = json_decode(wp_unslash($raw), true);
        if (!Publication::valid($data)) {
            return;
        }
        foreach ($data as &$fields) {
            $fields = array_intersect_key($fields, ('bp-group' === $kind ? array('title' => true,'content' => true,'meta' => true) : array('content' => true,'meta' => true)));
        }unset($fields);
        Socialize::save($kind, $id, $data);
    }
    public static function group_saved($group)
    {
        if (!is_object($group) || empty($group->id) || ((int)$group->creator_id !== get_current_user_id() && !self::allowed('bp-group', (int)$group->id))) {
            return;
        }
        self::save('bp-group', (int)$group->id, $group->creator_id);
    }
    public static function activity_saved($activity)
    {
        if (!is_object($activity) || empty($activity->id) || !in_array($activity->type, array('activity_update','activity_comment'), true)) {
            return;
        }
        self::save('bp-activity',(int)$activity->id,$activity->user_id);
    }
}
