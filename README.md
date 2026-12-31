# A Slow WordPress: Find and Fix It 🐌

![A Slow WordPress: Find and Fix It](cover.png)

> Why WordPress is slow: count queries, N+1, transients, object cache, autoloaded options, page cache, images and heavy plugins.

📖 Read on the blog: [blog.zimin.dev/wordpress-slow-site-queries-transients-object-cache](https://blog.zimin.dev/wordpress-slow-site-queries-transients-object-cache/)

▶️ Live demo: [zimindev.github.io/blog-wordpress-fast-queries](https://zimindev.github.io/blog-wordpress-fast-queries/)

Hi, friends! "Install a cache plugin" is good advice, but it hides the problem and does not solve it: the admin area, the cart and the search are not cached. First let's find who is slow. In the demo the same page is made in three ways, and we count the queries to the database.

```php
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
```

Milliseconds in the browser jump, look at the number of queries. On a real server each of them also travels to the database and back.

## Measure first

- **Query Monitor**: slow queries, who made them, requests to other sites, the number of hooks.
- **The time of the first byte** (TTFB) in the tab Network. More than 600 ms without a cache means that PHP or the database is guilty.
- **PageSpeed Insights**: pictures, fonts, scripts.

```bash
wp profile stage --url=https://example.com/      # wp package install wp-cli/profile-command
```

A quick check for a guilty plugin: switch them off in halves on a copy of the site.

## Transients

```php
$rates = get_transient('pizza_rates');
if ($rates === false) {
    $response = wp_remote_get('https://api.example.com/rates', ['timeout' => 5]);
    $rates = is_wp_error($response) ? [] : json_decode(wp_remote_retrieve_body($response), true);
    set_transient('pizza_rates', $rates, $rates ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS);
}
```

- Never call someone else's API on each page view: their server hangs, and yours hangs too.
- Remember errors for a short time as well.
- Clear when the data changes:

```php
add_action('save_post_post', fn () => delete_transient('pizza_sum'));
```

- `false` means "nothing here". If `false` can be a result, save an array.
- The time is a maximum. The value may disappear earlier.

## Object cache

By default the cache of WordPress lives for one request. With Redis or Memcached it lives between requests, and transients also move from the database to memory. For a shop or a forum it is the biggest gain.

```bash
wp plugin install redis-cache --activate && wp redis enable
```

```php
$key = 'menu_' . md5(wp_json_encode($args));
$ids = wp_cache_get($key, 'pizza');
if ($ids === false) {
    $ids = (new WP_Query($args + ['fields' => 'ids']))->posts;
    wp_cache_set($key, $ids, 'pizza', 600);
}
```

## Autoloaded options

They are read on every page. Up to 800 KB is normal, several megabytes are not.

```bash
wp option list --autoload=on --fields=option_name,size_bytes --format=csv | sort -t, -k2 -rn | head
wp option set-autoload old_plugin_log no
```

For your own rarely used settings: `update_option('pizza_log', $data, false);`

## Page cache

A ready HTML without PHP at all. LiteSpeed Cache, WP Super Cache, Cache Enabler or a cache in Nginx. Do not cache the cart, checkout, the account and pages with a nonce for a long time.

One cache plugin, not three.

## The front end

- Pictures: WebP or AVIF, the right size, `fetchpriority="high"` for the first one. WordPress adds `loading="lazy"` itself.
- Fonts from your own server, two styles instead of ten.
- Sliders, chat, a map, four counters: each of them is often heavier than the whole WordPress.
- Remove styles of plugins from pages where they are not needed.

## The database

```bash
wp post delete $(wp post list --post_type=revision --format=ids) --force
wp transient delete --expired
wp db optimize
```

It frees space but rarely speeds things up. It is better to limit revisions: `define('WP_POST_REVISIONS', 5);`

## PHP and hosting

A new version of PHP and switched on OPcache give more than ten plugins "for speed". And if the hosting costs as much as a cup of coffee, sometimes the honest answer is to change the hosting.

Read more: [Optimization](https://developer.wordpress.org/advanced-administration/performance/optimization/).

## Code examples

The demo is in `index.html`, `style.css` and `script.js`. It runs a real WordPress in the browser with [php-wasm](https://github.com/seanmorris/php-wasm) and [blog-wordpress-playground](https://github.com/zimindev/blog-wordpress-playground). All snippets from the article as separate files:

- [01-intro.php](examples/01-intro.php)
- [02-measure-first.sh](examples/02-measure-first.sh)
- [03-transients.php](examples/03-transients.php)
- [04-transients.php](examples/04-transients.php)
- [05-object-cache.sh](examples/05-object-cache.sh)
- [06-object-cache.php](examples/06-object-cache.php)
- [07-autoloaded-options.sh](examples/07-autoloaded-options.sh)
- [08-the-database.sh](examples/08-the-database.sh)

---

Author: [Sasha Zimin](https://zimin.dev) · Blog: [blog.zimin.dev](https://blog.zimin.dev)
