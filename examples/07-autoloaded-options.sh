wp option list --autoload=on --fields=option_name,size_bytes --format=csv | sort -t, -k2 -rn | head
wp option set-autoload old_plugin_log no
