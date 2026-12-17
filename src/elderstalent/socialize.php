<?php
/** Socialize (BuddyPress Groups & Activities) translation storage and hooks. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined('ABSPATH') || exit;

final class Socialize {
 public const EXCLUDED_ACTIVITY_TYPES = array(
  'new_blog_lesson',
  'new_blog_quiz',
  'new_blog_assignment',
  'reign_tutorlms_user_creates_lesson',
  'reign_tutorlms_user_updated_lesson',
  '_tutor_lesson_creates',
  '_tutor_lesson_updated',
 );

 public static function boot() {
  add_action('bp_groups_admin_meta_boxes', array(__CLASS__, 'group_metabox'));
  add_action('bp_group_admin_edit_after', array(__CLASS__, 'save_group'));
  add_action('bp_activity_admin_meta_boxes', array(__CLASS__, 'activity_metabox'));
  add_action('bp_activity_admin_edit_after', array(__CLASS__, 'save_activity'), 10, 2);
  add_filter('bp_get_group_name', array(__CLASS__, 'group_name'), 20, 2);
  add_filter('bp_get_group_description', array(__CLASS__, 'group_description'), 20, 2);
  add_filter('bp_get_activity_content_body', array(__CLASS__, 'activity_content'), 20, 2);
 }

 private static function frontend() {
  return !is_admin() && !(defined('REST_REQUEST') && REST_REQUEST);
 }

 public static function is_excluded_activity($activity) {
  $type = is_object($activity) ? ($activity->type ?? '') : '';
  return in_array($type, self::EXCLUDED_ACTIVITY_TYPES, true);
 }

 public static function can_edit($kind, $id) {
  $id = (int) $id;
  if ($id < 1) { return false; }
  $capable = function_exists('bp_current_user_can') ? bp_current_user_can('bp_moderate') : current_user_can('manage_options');
  if (!$capable && !current_user_can('manage_options')) { return false; }
  if ('bp-group' === $kind) {
   return !function_exists('groups_get_group') || (bool) groups_get_group($id)->id;
  }
  if ('bp-activity' === $kind) {
   if (class_exists('BP_Activity_Activity')) {
    $activity = new \BP_Activity_Activity($id);
    if (empty($activity->id) || self::is_excluded_activity($activity)) { return false; }
   }
   return true;
  }
  return false;
 }

 public static function read($kind, $id, $locale) {
  $out = array();
  $fields = 'bp-group' === $kind ? array('title', 'content', 'meta') : array('content', 'meta');
  foreach ($fields as $field) {
   $key = '_et_i18n_' . $locale . '_' . $field;
   if ('bp-group' === $kind && function_exists('groups_get_groupmeta')) {
    $out[$field] = groups_get_groupmeta($id, $key, true);
   } elseif ('bp-activity' === $kind && function_exists('bp_activity_get_meta')) {
    $out[$field] = bp_activity_get_meta($id, $key, true);
   } else {
    $out[$field] = get_metadata($kind, $id, $key, true);
   }
  }
  return $out;
 }

 public static function save($kind, $id, $translations) {
  if (!is_array($translations)) { return; }
  $allowed = 'bp-group' === $kind ? array('title', 'content') : array('content');
  foreach ($translations as $locale => $fields) {
   if (!Translations::locale($locale) || 'en' === $locale || !is_array($fields)) { continue; }
   foreach ($allowed as $field) {
    if (isset($fields[$field]) && is_string($fields[$field])) {
     $clean = 'title' === $field ? sanitize_text_field($fields[$field]) : wp_kses_post($fields[$field]);
     self::update_meta($kind, $id, '_et_i18n_' . $locale . '_' . $field, wp_slash($clean));
    }
   }
   $meta = isset($fields['meta']) && is_array($fields['meta']) ? $fields['meta'] : array();
   self::update_meta($kind, $id, '_et_i18n_' . $locale . '_meta', array(
    'verified' => !empty($meta['verified']),
    'provider' => is_string($meta['provider'] ?? null) ? sanitize_key($meta['provider']) : '',
    'updated_by' => get_current_user_id(),
    'updated_at' => gmdate('c'),
   ));
  }
 }

 private static function update_meta($kind, $id, $key, $value) {
  if ('bp-group' === $kind && function_exists('groups_update_groupmeta')) {
   groups_update_groupmeta($id, $key, $value);
  } elseif ('bp-activity' === $kind && function_exists('bp_activity_update_meta')) {
   bp_activity_update_meta($id, $key, $value);
  } else {
   update_metadata($kind, $id, $key, $value);
  }
 }

 public static function group_metabox() {
  if (!function_exists('get_current_screen') || !self::can_edit('bp-group', absint($_GET['gid'] ?? 0))) { return; }
  add_meta_box('et-bp-group-translations', 'EldersTalent translations', array(__CLASS__, 'render_group_metabox'), get_current_screen()->id, 'normal', 'default');
 }

 public static function render_group_metabox($group) {
  $id = is_object($group) ? (int) ($group->id ?? 0) : absint($_GET['gid'] ?? 0);
  if ($id < 1) { return; }
  Admin::editor('bp-group', $id);
 }

 public static function save_group($group_id) {
  if (!self::can_edit('bp-group', $group_id)) { return; }
  $data = Admin::submitted('bp-group', (int) $group_id);
  if (null !== $data) { self::save('bp-group', (int) $group_id, $data); }
 }

 public static function activity_metabox() {
  $id = absint($_GET['aid'] ?? 0);
  if (!function_exists('get_current_screen') || !self::can_edit('bp-activity', $id)) { return; }
  add_meta_box('et-bp-activity-translations', 'EldersTalent translations', array(__CLASS__, 'render_activity_metabox'), get_current_screen()->id, 'normal', 'default');
 }

 public static function render_activity_metabox($activity) {
  $id = is_object($activity) ? (int) ($activity->id ?? 0) : absint($_GET['aid'] ?? 0);
  if ($id < 1 || (is_object($activity) && self::is_excluded_activity($activity))) { return; }
  Admin::editor('bp-activity', $id);
 }

 public static function save_activity($activity, $error = false) {
  if ($error || !is_object($activity) || empty($activity->id) || !self::can_edit('bp-activity', (int) $activity->id) || self::is_excluded_activity($activity)) { return; }
  $data = Admin::submitted('bp-activity', (int) $activity->id);
  if (null !== $data) { self::save('bp-activity', (int) $activity->id, $data); }
 }

 public static function group_name($name, $group = null) {
  if (!self::frontend() || !is_object($group) || empty($group->id)) { return $name; }
  $locale = Translations::active();
  if ('en' === $locale) { return $name; }
  $data = self::read('bp-group', (int) $group->id, $locale);
  return is_string($data['title'] ?? null) && '' !== $data['title'] ? $data['title'] : $name;
 }

 public static function group_description($description, $group = null) {
  if (!self::frontend() || !is_object($group) || empty($group->id)) { return $description; }
  $locale = Translations::active();
  if ('en' === $locale) { return $description; }
  $data = self::read('bp-group', (int) $group->id, $locale);
  return is_string($data['content'] ?? null) && '' !== $data['content'] ? $data['content'] : $description;
 }

 public static function activity_content($content, $activity = null) {
  if (!self::frontend() || !is_object($activity) || empty($activity->id) || self::is_excluded_activity($activity)) { return $content; }
  $locale = Translations::active();
  if ('en' === $locale) { return $content; }
  $data = self::read('bp-activity', (int) $activity->id, $locale);
  return is_string($data['content'] ?? null) && '' !== $data['content'] ? $data['content'] : $content;
 }
}
