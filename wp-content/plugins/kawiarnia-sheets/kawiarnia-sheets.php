<?php
/**
 * Plugin Name:      Kawiarnia — Google Sheets
 * Description:      Eksport opłaconych zamówień i import cen oraz stanów z Arkusza Google.
 * Version:          0.1.0
 * Requires PHP:     8.2
 * Requires Plugins: woocommerce
 * Text Domain:      kawiarnia-sheets
 */

defined( 'ABSPATH' ) || exit;

$kawiarnia_sheets_autoload = __DIR__ . '/vendor/autoload.php';

if ( is_readable( $kawiarnia_sheets_autoload ) ) {
    require_once $kawiarnia_sheets_autoload;
} else {
    spl_autoload_register( static function ( $class ): void {
        $prefix = 'Kawiarnia\\Sheets\\';

        if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
            return;
        }

        $file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';

        if ( is_readable( $file ) ) {
            require_once $file;
        }
    } );
}

register_activation_hook( __FILE__, [ Kawiarnia\Sheets\Plugin::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ Kawiarnia\Sheets\Plugin::class, 'deactivate' ] );

add_action( 'plugins_loaded', static function (): void {
    ( new Kawiarnia\Sheets\Plugin() )->init();
} );