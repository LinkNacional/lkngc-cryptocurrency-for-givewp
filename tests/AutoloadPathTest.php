<?php
/**
 * Regressão: o main file precisa carregar o próprio autoload independente do
 * diretório de trabalho do processo que o inclui.
 *
 * O arquivo usa `require_once 'vendor/autoload.php'` — caminho relativo, e o
 * CWD entra na resolução (include_path começa em "."). Quando outro harness
 * (phpunit, script de build, CLI de outro plugin) roda com CWD diferente, um
 * `vendor/autoload.php` alheio ganha a corrida, o autoloader deste plugin
 * nunca é registrado e o load morre com "Class ... not found".
 *
 * @package Lkngc\CryptocurrencyForGivewp\Tests
 */

namespace Lkngc\CryptocurrencyForGivewp\Tests;

use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * @coversNothing
 */
final class AutoloadPathTest extends PHPUnitTestCase {
    /**
     * Inclui o main file com CWD num diretório que tem um vendor/autoload.php
     * impostor e confere que as classes do plugin foram mesmo registradas.
     */
    public function test_main_file_carrega_o_proprio_autoload_ignorando_o_cwd(): void {
        $plugin_dir = dirname( __DIR__ );
        $tmp        = sys_get_temp_dir() . '/lkngc-autoload-' . bin2hex( random_bytes( 4 ) );

        // Isca: vendor/autoload.php que não registra nada do plugin.
        mkdir( $tmp . '/decoy/vendor', 0777, true );
        file_put_contents(
            $tmp . '/decoy/vendor/autoload.php',
            "<?php\necho 'DECOY_AUTOLOAD';\n"
        );

        // Stubs mínimos de WordPress: o main file só precisa deles para definir
        // constantes, registrar hooks e montar as classes.
        $stubs = <<<'PHP'
<?php
define( 'ABSPATH', __DIR__ . '/' );
function plugin_dir_path( $f ) { return rtrim( dirname( $f ), '/' ) . '/'; }
function plugin_dir_url( $f ) { return 'http://example.org/' . basename( dirname( $f ) ) . '/'; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function register_activation_hook( $f, $c ) {}
function register_deactivation_hook( $f, $c ) {}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function load_plugin_textdomain( ...$a ) {}
PHP;
        file_put_contents( $tmp . '/stubs.php', $stubs );

        $probe = <<<PHP
<?php
require '{$tmp}/stubs.php';
chdir( '{$tmp}/decoy' );
require '{$plugin_dir}/lkngc-cryptocurrency-for-givewp.php';
echo 'CLASSES=', class_exists( 'Lkngc\\\\CryptocurrencyForGivewp\\\\Includes\\\\LkngcCryptocurrencyForGivewp' ) ? '1' : '0';
PHP;
        file_put_contents( $tmp . '/probe.php', $probe );

        $output = $this->run_php( $tmp . '/probe.php' );

        $this->assertStringContainsString(
            'CLASSES=1',
            $output,
            "O main file carregou o autoload errado quando o CWD não era a pasta do plugin. Saída: {$output}"
        );
        $this->assertStringNotContainsString(
            'DECOY_AUTOLOAD',
            $output,
            "O vendor/autoload.php do CWD foi incluído no lugar do próprio plugin. Saída: {$output}"
        );

        $this->rmdir_recursive( $tmp );
    }

    /**
     * Roda um script PHP em subprocesso e devolve stdout+stderr.
     *
     * Um fatal no subprocesso não derruba a suíte: vira saída e a asserção falha.
     *
     * @param string $script Caminho do script.
     *
     * @return string
     */
    private function run_php( string $script ): string {
        $cmd = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' 2>&1';
        $out = shell_exec( $cmd );

        return is_string( $out ) ? $out : '';
    }

    /**
     * Remove um diretório temporário.
     *
     * @param string $dir Diretório.
     *
     * @return void
     */
    private function rmdir_recursive( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        foreach ( scandir( $dir ) as $entry ) {
            if ( '.' === $entry || '..' === $entry ) {
                continue;
            }

            $path = $dir . '/' . $entry;
            is_dir( $path ) ? $this->rmdir_recursive( $path ) : unlink( $path );
        }

        rmdir( $dir );
    }
}
