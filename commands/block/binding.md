# wp block binding

Retrieves details on registered block binding sources.

Available since WP-CLI 3.0.0.

Get information on block binding sources from the WP_Block_Bindings_Registry. Block bindings allow dynamic data to be connected to block attributes.

### EXAMPLES

    # List all registered binding sources
    $ wp block binding list

    # Get details about the post-meta binding
    $ wp block binding get core/post-meta --format=json


