<?php

$rates = get_transient('pizza_rates');
if ($rates === false) {
    $response = wp_remote_get('https://api.example.com/rates', ['timeout' => 5]);
    $rates = is_wp_error($response) ? [] : json_decode(wp_remote_retrieve_body($response), true);
    set_transient('pizza_rates', $rates, $rates ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS);
}
