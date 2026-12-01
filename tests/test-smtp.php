<?php
/**
 * Unit tests for Open Forms SMTP module.
 * Run: php tests/test-smtp.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['opts']   = array();
$GLOBALS['consts'] = array();

// ---- WordPress stubs ----
if ( ! function_exists( 'filter_var' ) ) {
	function filter_var( $var, $filter, $options = null ) {
		if ( FILTER_VALIDATE_BOOLEAN === $filter ) {
			if ( is_bool( $var ) ) {
				return $var;
			}
			if ( is_string( $var ) ) {
				return in_array( strtolower( $var ), array( '1', 'true', 'on', 'yes' ), true );
			}
			return (bool) $var;
		}
		return $var;
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		return $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		return isset( $GLOBALS['opts'][ $option ] ) ? $GLOBALS['opts'][ $option ] : $default;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $function, $priority = 10 ) {
		// Hook registration (no-op for tests).
	}
}

class Of_Test_PHPMailer {
	public $Mailer = '';
	public $Host = '';
	public $Port = 587;
	public $SMTPSecure = '';
	public $SMTPAuth = false;
	public $Username = '';
	public $Password = '';
	public $FromEmail = '';
	public $FromName = '';

	public function isSMTP() {
		$this->Mailer = 'smtp';
	}

	public function setFrom( $email, $name, $auto = true ) {
		$this->FromEmail = $email;
		$this->FromName = $name;
	}
}

function of_opt( $key, $default = '' ) {
	return get_option( $key, $default );
}

// Test helper functions to mock defined() and constant()
function of_smtp_const_defined( $const ) {
	return isset( $GLOBALS['consts'][ $const ] );
}

function of_smtp_const_value( $const ) {
	return $GLOBALS['consts'][ $const ] ?? null;
}

// ---- Load SMTP module ----
require __DIR__ . '/../assets/includes/smtp/open-forms-smtp.php';

// ---- Tiny test harness ----
$pass = 0;
$fail = 0;

function t( $name, $cond ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
		echo "  ✓ $name\n";
	} else {
		$fail++;
		echo "  ✗ $name\n";
	}
}

function wp_json_encode( $data ) {
	return json_encode( $data );
}

echo "\n=== SMTP Configuration Tests ===\n\n";

// ---- Test: of_smtp_setting() ----
echo "of_smtp_setting()\n";

$GLOBALS['opts']   = array();
$GLOBALS['consts'] = array();

t( 'returns default when nothing set', of_smtp_setting( 'OF_TEST', 'test_key', 'default' ) === 'default' );

$GLOBALS['opts']['test_key'] = 'option_value';
t( 'returns option when constant not defined', of_smtp_setting( 'OF_TEST', 'test_key', 'default' ) === 'option_value' );

$GLOBALS['consts']['OF_TEST'] = 'constant_value';
t( 'returns constant when defined (priority over option)', of_smtp_setting( 'OF_TEST', 'test_key', 'default' ) === 'constant_value' );

$GLOBALS['opts']   = array();
$GLOBALS['consts'] = array();

// ---- Test: of_get_smtp_config() ----
echo "\nof_get_smtp_config()\n";

$cfg = of_get_smtp_config();
t( 'returns array structure', is_array( $cfg ) );
t( 'has enabled key', isset( $cfg['enabled'] ) );
t( 'has host key', isset( $cfg['host'] ) );
t( 'has port key', isset( $cfg['port'] ) );
t( 'has encryption key', isset( $cfg['encryption'] ) );
t( 'has auth key', isset( $cfg['auth'] ) );
t( 'has username key', isset( $cfg['username'] ) );
t( 'has password key', isset( $cfg['password'] ) );
t( 'has from_email key', isset( $cfg['from_email'] ) );
t( 'has from_name key', isset( $cfg['from_name'] ) );

// ---- Test: Default values ----
echo "\nDefault Values\n";

$cfg = of_get_smtp_config();
t( 'enabled defaults to false', $cfg['enabled'] === false );
t( 'host defaults to empty', $cfg['host'] === '' );
t( 'port defaults to 587', $cfg['port'] === 587 );
t( 'encryption defaults to tls', $cfg['encryption'] === 'tls' );
t( 'auth defaults to true', $cfg['auth'] === true );

// ---- Test: Port validation ----
echo "\nPort Validation\n";

$GLOBALS['opts']['smtp_port'] = 0;
$cfg = of_get_smtp_config();
t( 'port below 1 becomes 1', $cfg['port'] === 1 );

$GLOBALS['opts']['smtp_port'] = 65536;
$cfg = of_get_smtp_config();
t( 'port above 65535 becomes 65535', $cfg['port'] === 65535 );

$GLOBALS['opts']['smtp_port'] = 'not_a_number';
$cfg = of_get_smtp_config();
t( 'non-integer port becomes 1', $cfg['port'] === 1 );

$GLOBALS['opts']['smtp_port'] = 465;
$cfg = of_get_smtp_config();
t( 'valid port 465 is accepted', $cfg['port'] === 465 );

$GLOBALS['opts'] = array();

// ---- Test: Encryption validation ----
echo "\nEncryption Validation\n";

$GLOBALS['opts']['smtp_encryption'] = 'tls';
$cfg = of_get_smtp_config();
t( 'encryption tls is valid', $cfg['encryption'] === 'tls' );

$GLOBALS['opts']['smtp_encryption'] = 'ssl';
$cfg = of_get_smtp_config();
t( 'encryption ssl is valid', $cfg['encryption'] === 'ssl' );

$GLOBALS['opts']['smtp_encryption'] = 'none';
$cfg = of_get_smtp_config();
t( 'encryption none becomes empty string', $cfg['encryption'] === '' );

$GLOBALS['opts']['smtp_encryption'] = '';
$cfg = of_get_smtp_config();
t( 'encryption empty string stays empty', $cfg['encryption'] === '' );

$GLOBALS['opts']['smtp_encryption'] = 'invalid';
$cfg = of_get_smtp_config();
t( 'encryption invalid defaults to tls', $cfg['encryption'] === 'tls' );

$GLOBALS['opts']['smtp_encryption'] = 'TLS';
$cfg = of_get_smtp_config();
t( 'encryption is case-insensitive (TLS -> tls)', $cfg['encryption'] === 'tls' );

$GLOBALS['opts'] = array();

// ---- Test: Boolean conversion ----
echo "\nBoolean Conversion\n";

$GLOBALS['opts']['smtp_enabled'] = true;
$cfg = of_get_smtp_config();
t( 'enabled true stays true', $cfg['enabled'] === true );

$GLOBALS['opts']['smtp_enabled'] = 'true';
$cfg = of_get_smtp_config();
t( 'enabled string "true" becomes true', $cfg['enabled'] === true );

$GLOBALS['opts']['smtp_enabled'] = '1';
$cfg = of_get_smtp_config();
t( 'enabled string "1" becomes true', $cfg['enabled'] === true );

$GLOBALS['opts']['smtp_enabled'] = false;
$cfg = of_get_smtp_config();
t( 'enabled false stays false', $cfg['enabled'] === false );

$GLOBALS['opts']['smtp_enabled'] = 0;
$cfg = of_get_smtp_config();
t( 'enabled 0 becomes false', $cfg['enabled'] === false );

$GLOBALS['opts'] = array();

// ---- Test: Email sanitization ----
echo "\nEmail Sanitization\n";

$GLOBALS['opts']['smtp_from_email'] = '  test@example.com  ';
$cfg = of_get_smtp_config();
t( 'from_email is trimmed', $cfg['from_email'] === 'test@example.com' );

$GLOBALS['opts']['smtp_from_email'] = 'TEST@EXAMPLE.COM';
$cfg = of_get_smtp_config();
t( 'from_email is lowercase', $cfg['from_email'] === 'test@example.com' );

$GLOBALS['opts'] = array();

// ---- Test: of_verify_smtp_config() ----
echo "\nof_verify_smtp_config()\n";

$GLOBALS['opts']   = array();
$GLOBALS['consts'] = array();
$result = of_verify_smtp_config();
t( 'returns invalid when SMTP disabled', $result['valid'] === false );
t( 'disabled config has error message', ! empty( $result['error'] ) );

$GLOBALS['opts']['smtp_enabled'] = true;
$GLOBALS['opts']['smtp_host'] = '';
$GLOBALS['opts']['smtp_auth'] = true;
$GLOBALS['opts']['smtp_username'] = '';
$GLOBALS['opts']['smtp_password'] = '';
$result = of_verify_smtp_config();
t( 'returns invalid when host is empty', $result['valid'] === false );
t( 'missing host has error message', ! empty( $result['error'] ) );

$GLOBALS['opts']['smtp_enabled'] = true;
$GLOBALS['opts']['smtp_host'] = 'smtp.example.com';
$GLOBALS['opts']['smtp_auth'] = false;
$GLOBALS['opts']['smtp_username'] = '';
$GLOBALS['opts']['smtp_password'] = '';
$result = of_verify_smtp_config();
t( 'returns valid when host and enabled', $result['valid'] === true );
t( 'valid config has no error', $result['error'] === '' );

$GLOBALS['opts']['smtp_auth'] = true;
$GLOBALS['opts']['smtp_username'] = 'user';
$result = of_verify_smtp_config();
t( 'returns invalid when auth enabled but no password', $result['valid'] === false );

$GLOBALS['opts']['smtp_password'] = 'pass';
$result = of_verify_smtp_config();
t( 'returns valid when auth enabled with credentials', $result['valid'] === true );

$GLOBALS['opts']['smtp_auth'] = false;
$GLOBALS['opts']['smtp_username'] = '';
$GLOBALS['opts']['smtp_password'] = '';
$result = of_verify_smtp_config();
t( 'returns valid when auth disabled', $result['valid'] === true );

$GLOBALS['opts'] = array();

// ---- Test: of_configure_phpmailer() ----
echo "\nof_configure_phpmailer()\n";

$phpmailer = new Of_Test_PHPMailer();
of_configure_phpmailer( $phpmailer );
t( 'does nothing when SMTP disabled', $phpmailer->Mailer === '' );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_enabled'] = true;
of_configure_phpmailer( $phpmailer );
t( 'does nothing when host is empty', $phpmailer->Mailer === '' );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_enabled'] = true;
$GLOBALS['opts']['smtp_host'] = 'smtp.example.com';
of_configure_phpmailer( $phpmailer );
t( 'enables SMTP mode', $phpmailer->Mailer === 'smtp' );
t( 'sets host', $phpmailer->Host === 'smtp.example.com' );
t( 'sets port', $phpmailer->Port === 587 );
t( 'sets encryption', $phpmailer->SMTPSecure === 'tls' );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_port'] = 465;
$GLOBALS['opts']['smtp_encryption'] = 'ssl';
of_configure_phpmailer( $phpmailer );
t( 'respects custom port', $phpmailer->Port === 465 );
t( 'respects custom encryption', $phpmailer->SMTPSecure === 'ssl' );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_auth'] = true;
$GLOBALS['opts']['smtp_username'] = 'user@example.com';
$GLOBALS['opts']['smtp_password'] = 'secretpass';
of_configure_phpmailer( $phpmailer );
t( 'enables SMTP auth when credentials present', $phpmailer->SMTPAuth === true );
t( 'sets username', $phpmailer->Username === 'user@example.com' );
t( 'sets password', $phpmailer->Password === 'secretpass' );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_auth'] = false;
of_configure_phpmailer( $phpmailer );
t( 'disables SMTP auth when not configured', $phpmailer->SMTPAuth === false );

$phpmailer = new Of_Test_PHPMailer();
$GLOBALS['opts']['smtp_from_email'] = 'noreply@example.com';
$GLOBALS['opts']['smtp_from_name'] = 'Test Bot';
of_configure_phpmailer( $phpmailer );
t( 'sets from email', isset( $phpmailer->FromEmail ) && $phpmailer->FromEmail === 'noreply@example.com' );
t( 'sets from name', isset( $phpmailer->FromName ) && $phpmailer->FromName === 'Test Bot' );

// ---- Test: Respects existing SMTP configuration ----
echo "\nRespect Existing Configuration\n";

$phpmailer = new Of_Test_PHPMailer();
$phpmailer->Mailer = 'smtp';
$original_host = $phpmailer->Host;
$GLOBALS['opts']['smtp_enabled'] = true;
$GLOBALS['opts']['smtp_host'] = 'smtp.example.com';
of_configure_phpmailer( $phpmailer );
t( 'respects already configured SMTP (Mailer property)', $phpmailer->Host === $original_host );

// ---- Test: Constants override options ----
echo "\nConstants Override Options\n";

$GLOBALS['opts']   = array(
	'smtp_enabled' => false,
	'smtp_host'    => 'option.example.com',
	'smtp_port'    => 587,
);
$GLOBALS['consts'] = array(
	'OF_SMTP_ENABLED' => true,
	'OF_SMTP_HOST'    => 'constant.example.com',
	'OF_SMTP_PORT'    => 465,
);

$cfg = of_get_smtp_config();
t( 'constant OF_SMTP_ENABLED overrides option', $cfg['enabled'] === true );
t( 'constant OF_SMTP_HOST overrides option', $cfg['host'] === 'constant.example.com' );
t( 'constant OF_SMTP_PORT overrides option', $cfg['port'] === 465 );

$phpmailer = new Of_Test_PHPMailer();
of_configure_phpmailer( $phpmailer );
t( 'PHPMailer uses config from constants', $phpmailer->Host === 'constant.example.com' );
t( 'PHPMailer uses port from constants', $phpmailer->Port === 465 );

$GLOBALS['opts']   = array();
$GLOBALS['consts'] = array();

// ---- Test: Non-object PHPMailer ----
echo "\nError Handling\n";

$result = of_configure_phpmailer( null );
t( 'handles null PHPMailer gracefully', $result === null );

$result = of_configure_phpmailer( 'not an object' );
t( 'handles non-object PHPMailer gracefully', $result === null );

echo "\n=== Results ===\n";
echo "Passed: $pass\n";
echo "Failed: $fail\n\n";

exit( $fail > 0 ? 1 : 0 );
