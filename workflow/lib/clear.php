<?php

require_once dirname(__DIR__, 2) . '/alfred/Alfred.php';

$messages = \Alfred\getTranslation('config');
echo $messages[\Alfred\emptyCacheDirectory() ? 'cache_deleted' : 'cache_failed'];
