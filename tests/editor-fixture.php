<?php
// Reuse deterministic WP boundary fixtures, suppress their test output.
ob_start(); require __DIR__.'/translations.php'; ob_end_clean();
function wp_nonce_field($action,$name){echo '<input type="hidden" name="'.$name.'" value="valid">';}
echo '<!doctype html><html><head><meta charset="utf-8"></head><body><input id="title" value="Live English title"><textarea id="excerpt">Live excerpt</textarea><textarea id="content">&lt;p&gt;Live content {{name}}&lt;/p&gt;</textarea>';
EldersTalent\Polylang\Admin::editor('post',42);
echo '<input id="name" value="Live term name"><textarea id="description">Live term description</textarea>';
EldersTalent\Polylang\Admin::editor('term',12);
echo '<table><tr><td class="column-string">Hello {{name}}</td><td><input name="translation[ta][1]" value=""></td></tr></table>';
echo '<div id="et-app-strings"><select id="et-app-locale"><option>hi</option><option>ta</option></select><button id="et-app-load">Load</button><button id="et-app-save" disabled>Save</button><textarea id="et-app-json" disabled></textarea><p id="et-app-status"></p></div></body></html>';
