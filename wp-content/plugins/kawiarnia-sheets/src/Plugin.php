<?php
namespace Kawiarnia\Sheets;

defined( 'ABSPATH' ) || exit;

final class Plugin {
    public function init(): void {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', [ $this, 'woocommerce_notice' ] );
            return;
        }

        $sheets_factory = static fn(): SheetsGateway => new SheetsClient();

        ( new Settings() )->init();
        ( new OrderExporter( $sheets_factory ) )->init();
        ( new StockImporter( $sheets_factory ) )->init();
    }

    public static function activate(): void {
        add_option( Settings::OPTION, [ 'spreadsheet_id' => '' ] );
    }

    public static function deactivate(): void {
        if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
            return;
        }

        as_unschedule_all_actions( StockImporter::HOOK, null, StockImporter::GROUP );
    }

    public function woocommerce_notice(): void {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        echo '<div class="notice notice-error"><p>'
            . esc_html__( 'Kawiarnia — Google Sheets wymaga aktywnego WooCommerce.', 'kawiarnia-sheets' )
            . '</p></div>';
    }
}