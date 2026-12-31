<?php
function measure(string $name, callable $code): void
{
    global $wpdb;
    wp_cache_flush();
    get_option('siteurl');
    $queries = $wpdb->num_queries;
    $time = microtime(true);
    $result = $code();
    printf("%-26s %3d queries  %5.1f ms  %s\n", $name, $wpdb->num_queries - $queries, (microtime(true) - $time) * 1000, $result);
}

demo(function () {
    foreach (range(1, 60) as $n) {
        $id = wp_insert_post(['post_title' => "Pizza $n", 'post_status' => 'publish', 'post_category' => [2 + $n % 3]]);
        update_post_meta($id, 'price', 100 + $n);
    }
    global $wpdb;

    // ❌ a query for each post
    measure('One by one', function () use ($wpdb) {
        $sum = 0;
        foreach ($wpdb->get_col("SELECT ID FROM $wpdb->posts WHERE post_type = 'post' AND post_status = 'publish'") as $id) {
            $sum += (int) get_post_meta($id, 'price', true);
        }
        return $sum;
    });

    // ✅ WP_Query loads posts and their fields with a few queries
    measure('WP_Query', function () {
        $posts = get_posts(['numberposts' => 100]);
        return array_sum(array_map(fn ($p) => (int) get_post_meta($p->ID, 'price', true), $posts));
    });

    // ✅✅ the result is remembered for an hour
    $cached = function () {
        $sum = get_transient('pizza_sum');
        if ($sum === false) {
            $posts = get_posts(['numberposts' => 100]);
            $sum = array_sum(array_map(fn ($p) => (int) get_post_meta($p->ID, 'price', true), $posts));
            set_transient('pizza_sum', $sum, HOUR_IN_SECONDS);
        }
        return $sum;
    };
    measure('Transient, first time', $cached);
    measure('Transient, second time', $cached);

    // what is loaded on EVERY page
    update_option('old_plugin_log', str_repeat('forgotten data ', 20000), true);
    echo "\nThe heaviest autoloaded options:\n";
    foreach ($wpdb->get_results("SELECT option_name, LENGTH(option_value) size FROM $wpdb->options
        WHERE autoload IN ('yes', 'on', 'auto', 'auto-on') ORDER BY size DESC LIMIT 3") as $row) {
        printf("  %-20s %d KB\n", $row->option_name, $row->size / 1024);
    }
});
