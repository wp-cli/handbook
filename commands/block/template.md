# wp block template

Retrieves details on block templates and template parts.

Available since WP-CLI 3.0.0.

Get information on block templates used in Full Site Editing (FSE) themes.

### EXAMPLES

    # List all templates
    $ wp block template list

    # List template parts for the header area
    $ wp block template list --type=wp_template_part --area=header

    # Get a specific template
    $ wp block template get twentytwentyfour//single


