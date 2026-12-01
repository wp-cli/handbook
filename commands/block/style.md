# wp block style

Retrieves details on registered block styles.

Available since WP-CLI 3.0.0.

Get information on block style variations from the WP_Block_Styles_Registry.

### EXAMPLES

    # List all registered block styles
    $ wp block style list

    # List styles for a specific block
    $ wp block style list --block=core/button

    # Get details about a specific style
    $ wp block style get core/button outline


