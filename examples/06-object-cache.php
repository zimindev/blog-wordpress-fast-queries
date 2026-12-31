<?php

$key = 'menu_' . md5(wp_json_encode($args));
$ids = wp_cache_get($key, 'pizza');
if ($ids === false) {
    $ids = (new WP_Query($args + ['fields' => 'ids']))->posts;
    wp_cache_set($key, $ids, 'pizza', 600);
}
