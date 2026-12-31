<?php

add_action('save_post_post', fn () => delete_transient('pizza_sum'));
