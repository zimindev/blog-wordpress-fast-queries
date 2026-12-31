wp post delete $(wp post list --post_type=revision --format=ids) --force
wp transient delete --expired
wp db optimize
