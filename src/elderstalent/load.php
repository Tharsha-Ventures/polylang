<?php
/** EldersTalent extensions. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
namespace EldersTalent\Polylang;
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/translations.php';
require_once __DIR__ . '/providers.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/rest.php';
require_once __DIR__ . '/rollout.php';
require_once __DIR__ . '/urls.php';
require_once __DIR__ . '/publication.php';
require_once __DIR__ . '/profiles.php';
require_once __DIR__ . '/quiz-strings.php';
require_once __DIR__ . '/socialize.php';
Translations::boot();
Admin::boot();
Rest::boot();
Rollout::boot();
Urls::boot();
Publication::boot();
Profiles::boot();
QuizStrings::boot();
Socialize::boot();
