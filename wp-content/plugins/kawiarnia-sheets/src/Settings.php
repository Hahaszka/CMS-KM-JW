<?php
namespace Kawiarnia\Sheets;

defined( 'ABSPATH' ) || exit;

final class Settings {
    public const OPTION = 'kawiarnia_sheets';
    public const PAGE = 'kawiarnia-sheets';
    private const NOTICE_PREFIX = 'kawiarnia_sheets_notice_';

    public function init(): void {
        add_action( 'admin_menu', [ $this, 'menu' ] );
        add_action( 'admin_init', [ $this, 'register' ] );
        add_action( 'admin_post_kawiarnia_sheets_test', [ $this, 'test_connection' ] );
        add_action( 'admin_post_kawiarnia_sheets_import', [ $this, 'import_now' ] );
        add_action( 'admin_notices', [ $this, 'admin_notice' ] );
        add_filter( 'option_page_capability_' . self::OPTION, static fn() => 'manage_woocommerce' );
    }

    public function menu(): void {
        add_submenu_page(
            'woocommerce',
            __( 'Google Sheets', 'kawiarnia-sheets' ),
            __( 'Google Sheets', 'kawiarnia-sheets' ),
            'manage_woocommerce',
            self::PAGE,
            [ $this, 'render' ]
        );
    }

    public function register(): void {
        register_setting(
            self::OPTION,
            self::OPTION,
            [
                'sanitize_callback' => [ $this, 'sanitize' ],
                'default' => [ 'spreadsheet_id' => '' ],
            ]
        );

        add_settings_section( 'main', __( 'Połączenie', 'kawiarnia-sheets' ), '__return_false', self::PAGE );
        add_settings_field(
            'spreadsheet_id',
            __( 'ID arkusza', 'kawiarnia-sheets' ),
            [ $this, 'field_spreadsheet' ],
            self::PAGE,
            'main'
        );
    }

    public function sanitize( $input ): array {
        $spreadsheet_id = is_array( $input ) ? ( $input['spreadsheet_id'] ?? '' ) : '';
        $spreadsheet_id = is_scalar( $spreadsheet_id ) ? (string) $spreadsheet_id : '';

        return [
            'spreadsheet_id' => preg_replace( '/[^A-Za-z0-9_-]/', '', $spreadsheet_id ),
        ];
    }

    public function field_spreadsheet(): void {
        printf(
            '<input type="text" class="regular-text" name="%1$s[spreadsheet_id]" value="%2$s" autocomplete="off">',
            esc_attr( self::OPTION ),
            esc_attr( self::get( 'spreadsheet_id' ) )
        );
        echo '<p class="description">'
            . esc_html__( 'Fragment adresu arkusza między /d/ a /edit. Udostępnij arkusz adresowi konta serwisowego.', 'kawiarnia-sheets' )
            . '</p>';
    }

    public function render(): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $report = get_option( StockImporter::REPORT_OPTION, [] );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Google Sheets', 'kawiarnia-sheets' ); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields( self::OPTION ); ?>
                <?php do_settings_sections( self::PAGE ); ?>
                <?php submit_button(); ?>
            </form>

            <hr>
            <h2><?php esc_html_e( 'Połączenie', 'kawiarnia-sheets' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="kawiarnia_sheets_test">
                <?php wp_nonce_field( 'kawiarnia_sheets_test' ); ?>
                <?php submit_button( __( 'Testuj połączenie', 'kawiarnia-sheets' ), 'secondary', 'submit', false ); ?>
            </form>

            <hr>
            <h2><?php esc_html_e( 'Import cen i stanów', 'kawiarnia-sheets' ); ?></h2>
            <p><?php esc_html_e( 'Arkusz Produkty: kolumny A: SKU, B: Cena, C: Stan; nagłówki w pierwszym wierszu.', 'kawiarnia-sheets' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="kawiarnia_sheets_import">
                <?php wp_nonce_field( 'kawiarnia_sheets_import' ); ?>
                <?php submit_button( __( 'Importuj teraz', 'kawiarnia-sheets' ), 'secondary', 'submit', false ); ?>
            </form>

            <?php $this->render_report( $report ); ?>
        </div>
        <?php
    }

    public function test_connection(): void {
        $this->authorize_action( 'kawiarnia_sheets_test' );

        try {
            $message = sprintf(
                /* translators: %s is the Google spreadsheet title. */
                __( 'Połączono z arkuszem: %s', 'kawiarnia-sheets' ),
                ( new SheetsClient() )->title()
            );
            $this->set_notice( $message, 'success' );
        } catch ( \Throwable $exception ) {
            wc_get_logger()->error( $exception->getMessage(), [ 'source' => 'kawiarnia-sheets' ] );
            $this->set_notice( $exception->getMessage(), 'error' );
        }

        $this->redirect();
    }

    public function import_now(): void {
        $this->authorize_action( 'kawiarnia_sheets_import' );

        try {
            $report = ( new StockImporter() )->import();
            $message = sprintf(
                /* translators: 1: number updated, 2: number of row errors. */
                __( 'Import zakończony. Zaktualizowano: %1$d, błędy wierszy: %2$d.', 'kawiarnia-sheets' ),
                $report['updated'],
                count( $report['errors'] )
            );
            $this->set_notice( $message, $report['errors'] ? 'warning' : 'success' );
        } catch ( \Throwable $exception ) {
            $this->set_notice( $exception->getMessage(), 'error' );
        }

        $this->redirect();
    }

    public function admin_notice(): void {
        if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || 'woocommerce_page_' . self::PAGE !== $screen->id ) {
            return;
        }

        $transient_key = self::NOTICE_PREFIX . get_current_user_id();
        $notice = get_transient( $transient_key );
        if ( ! is_array( $notice ) ) {
            return;
        }

        delete_transient( $transient_key );
        $class = in_array( $notice['type'] ?? '', [ 'success', 'warning' ], true ) ? $notice['type'] : 'error';
        printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $notice['message'] ?? '' ) );
    }

    public static function get( string $key ): string {
        $options = get_option( self::OPTION, [] );

        return is_array( $options ) ? (string) ( $options[ $key ] ?? '' ) : '';
    }

    public static function connection_is_configured(): bool {
        if ( '' === self::get( 'spreadsheet_id' ) || ! defined( 'KAWIARNIA_SHEETS_KEY_FILE' ) || ! is_readable( KAWIARNIA_SHEETS_KEY_FILE ) ) {
            return false;
        }

        $key_file = realpath( KAWIARNIA_SHEETS_KEY_FILE );
        $document_root = realpath( ABSPATH );

        return $key_file && ( ! $document_root || ! str_starts_with( $key_file, trailingslashit( $document_root ) ) );
    }

    private function render_report( $report ): void {
        if ( ! is_array( $report ) || empty( $report['time'] ) ) {
            echo '<h2>' . esc_html__( 'Ostatni import', 'kawiarnia-sheets' ) . '</h2>';
            echo '<p>' . esc_html__( 'Nie wykonano jeszcze importu.', 'kawiarnia-sheets' ) . '</p>';
            return;
        }

        echo '<h2>' . esc_html__( 'Ostatni import', 'kawiarnia-sheets' ) . '</h2>';
        printf(
            '<p>%1$s: %2$s. %3$s: %4$d. %5$s: %6$d.</p>',
            esc_html__( 'Czas', 'kawiarnia-sheets' ),
            esc_html( wp_date( 'Y-m-d H:i:s', (int) $report['time'] ) ),
            esc_html__( 'Zaktualizowano', 'kawiarnia-sheets' ),
            (int) ( $report['updated'] ?? 0 ),
            esc_html__( 'Błędy', 'kawiarnia-sheets' ),
            count( $report['errors'] ?? [] )
        );

        if ( ! empty( $report['errors'] ) && is_array( $report['errors'] ) ) {
            echo '<ul>';
            foreach ( $report['errors'] as $error ) {
                echo '<li>' . esc_html( $error ) . '</li>';
            }
            echo '</ul>';
        }
    }

    private function authorize_action( string $action ): void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Brak uprawnień.', 'kawiarnia-sheets' ), '', [ 'response' => 403 ] );
        }

        check_admin_referer( $action );
    }

    private function set_notice( string $message, string $type ): void {
        set_transient(
            self::NOTICE_PREFIX . get_current_user_id(),
            [ 'message' => $message, 'type' => $type ],
            MINUTE_IN_SECONDS
        );
    }

    private function redirect(): void {
        wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
        exit;
    }
}