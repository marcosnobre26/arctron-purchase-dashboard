<?php
/**
 * Plugin Name: Docker internal hosts
 * Description: Allows outbound HTTP requests to Docker Compose service names
 * (e.g. "nginx") that resolve to private IP ranges. WordPress rejects such
 * hosts unless this filter opts in — needed for the WooCommerce webhook that
 * delivers to http://nginx/integrations/woocommerce/orders.
 */

add_filter( 'http_request_host_is_external', static function ( $external, $host ) {
	if ( in_array( $host, array( 'nginx', 'php' ), true ) ) {
		return true;
	}

	return $external;
}, 10, 2 );
