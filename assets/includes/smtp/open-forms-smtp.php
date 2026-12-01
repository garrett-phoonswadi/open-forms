<?php
defined( 'ABSPATH' ) || exit;

/**
 * Resolve an SMTP setting from a wp-config.php constant first, then of_opt().
 *
 * @param string $constant Constant name to check first.
 * @param string $option_key Option key passed to of_opt().
 * @param mixed  $default Default value if neither is set.
 * @return mixed
 */
function of_smtp_setting( string $constant, string $option_key, $default = '' ) {
	$check_defined = function_exists( 'of_smtp_const_defined' ) ? 'of_smtp_const_defined' : 'defined';
	$get_constant = function_exists( 'of_smtp_const_value' ) ? 'of_smtp_const_value' : 'constant';

	if ( $check_defined( $constant ) ) {
		return $get_constant( $constant );
	}

	return function_exists( 'of_opt' ) ? of_opt( $option_key, $default ) : $default;
}

/**
 * Retrieve normalized SMTP configuration.
 *
 * @return array<string, mixed>
 */
function of_get_smtp_config(): array {
	$enabled = filter_var(
		of_smtp_setting( 'OF_SMTP_ENABLED', 'smtp_enabled', false ),
		FILTER_VALIDATE_BOOLEAN
	);

	$host = trim( (string) of_smtp_setting( 'OF_SMTP_HOST', 'smtp_host', '' ) );
	$port = max( 1, min( 65535, (int) of_smtp_setting( 'OF_SMTP_PORT', 'smtp_port', 587 ) ) );

	$encryption = strtolower( trim( (string) of_smtp_setting( 'OF_SMTP_ENCRYPTION', 'smtp_encryption', 'tls' ) ) );
	if ( ! in_array( $encryption, array( '', 'none', 'tls', 'ssl' ), true ) ) {
		$encryption = 'tls';
	}
	if ( 'none' === $encryption ) {
		$encryption = '';
	}

	$auth = filter_var(
		of_smtp_setting( 'OF_SMTP_AUTH', 'smtp_auth', true ),
		FILTER_VALIDATE_BOOLEAN
	);

	$username   = (string) of_smtp_setting( 'OF_SMTP_USER', 'smtp_username', '' );
	$password   = (string) of_smtp_setting( 'OF_SMTP_PASS', 'smtp_password', '' );
	$from_email = sanitize_email( (string) of_smtp_setting( 'OF_SMTP_FROM_EMAIL', 'smtp_from_email', '' ) );
	$from_name  = sanitize_text_field( (string) of_smtp_setting( 'OF_SMTP_FROM_NAME', 'smtp_from_name', '' ) );

	$config = array(
		'enabled'    => $enabled,
		'host'       => $host,
		'port'       => $port,
		'encryption' => $encryption,
		'auth'       => $auth,
		'username'   => $username,
		'password'   => $password,
		'from_email' => $from_email,
		'from_name'  => $from_name,
	);

	return apply_filters( 'of_smtp_config', $config );
}

/**
 * Verify SMTP configuration is valid.
 *
 * @return array<string, mixed> Array with 'valid' (bool) and 'error' (string) keys.
 */
function of_verify_smtp_config(): array {
	$cfg = of_get_smtp_config();

	if ( empty( $cfg['enabled'] ) ) {
		return array(
			'valid' => false,
			'error' => 'SMTP is disabled',
		);
	}

	if ( '' === $cfg['host'] ) {
		return array(
			'valid' => false,
			'error' => 'SMTP host is not configured',
		);
	}

	if ( $cfg['auth'] && ( '' === $cfg['username'] || '' === $cfg['password'] ) ) {
		return array(
			'valid' => false,
			'error' => 'SMTP authentication enabled but credentials missing',
		);
	}

	return array(
		'valid' => true,
		'error' => '',
	);
}

/**
 * Configure PHPMailer when Open Forms SMTP is enabled and valid.
 *
 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance passed by reference.
 * @return void
 */
function of_configure_phpmailer( $phpmailer ): void {
	if ( ! is_object( $phpmailer ) ) {
		return;
	}

	// Respect another plugin if it already switched PHPMailer into SMTP mode.
	if ( isset( $phpmailer->Mailer ) && 'smtp' === strtolower( $phpmailer->Mailer ) ) {
		return;
	}

	$cfg = of_get_smtp_config();

	if ( empty( $cfg['enabled'] ) || '' === $cfg['host'] ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Open Forms SMTP: Configuration incomplete or disabled.' );
		}
		return;
	}

	try {
		$phpmailer->isSMTP();
		$phpmailer->Host       = $cfg['host'];
		$phpmailer->Port       = $cfg['port'];
		$phpmailer->SMTPSecure = $cfg['encryption'];

		if ( $cfg['auth'] && ( '' !== $cfg['username'] || '' !== $cfg['password'] ) ) {
			$phpmailer->SMTPAuth = true;
			$phpmailer->Username = $cfg['username'];
			$phpmailer->Password = $cfg['password'];
		} else {
			$phpmailer->SMTPAuth = false;
		}

		if ( '' !== $cfg['from_email'] && method_exists( $phpmailer, 'setFrom' ) ) {
			$phpmailer->setFrom( $cfg['from_email'], $cfg['from_name'], false );
		}
	} catch ( Exception $e ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'Open Forms SMTP Error: ' . $e->getMessage() );
		}
	}
}
add_action( 'phpmailer_init', 'of_configure_phpmailer', 20 );
