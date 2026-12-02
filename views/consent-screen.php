<?php
/** @var array $data Vendor-validated OAuth consent view model. */
use ItouchCode\AbilitiesMcp\MediaReview;

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php esc_html_e( 'Connect to WordPress', 'itc-abilities-mcp' ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( plugins_url( 'assets/consent.css', dirname( __DIR__ ) . '/itc-abilities-mcp.php' ) ); ?>">
</head>
<body>
<main>
	<p class="site"><?php echo esc_html( $data['site_name'] ); ?></p>
	<h1><?php printf( esc_html__( 'Connect %s', 'itc-abilities-mcp' ), esc_html( $data['client_name'] ) ); ?></h1>
	<p><?php esc_html_e( 'Choose a read-only task to approve access now, or connect without abilities and manage access later in WordPress.', 'itc-abilities-mcp' ); ?></p>
	<form method="post" action="<?php echo esc_url( $data['consent_url'] ); ?>">
		<input type="hidden" name="state" value="<?php echo esc_attr( $data['state'] ); ?>">
		<?php wp_nonce_field( 'mcp_consent_' . $data['state'], 'mcp_consent_nonce' ); ?>
		<section aria-labelledby="itc-task-title">
			<h2 id="itc-task-title"><?php esc_html_e( 'Review missing alt text', 'itc-abilities-mcp' ); ?></h2>
			<p id="itc-task-help"><?php esc_html_e( 'The app can list editable images with empty alt text in the chosen collection and its subcollections. It cannot change images through this connection.', 'itc-abilities-mcp' ); ?></p>
			<label for="itc-task-collection"><?php esc_html_e( 'Media collection', 'itc-abilities-mcp' ); ?></label>
			<select id="itc-task-collection" name="itc_task_collection" aria-describedby="itc-task-help">
				<option value=""><?php esc_html_e( 'Connect without abilities', 'itc-abilities-mcp' ); ?></option>
				<?php foreach ( MediaReview::collections() as $term ) : ?>
					<option value="<?php echo esc_attr( (string) $term->term_id ); ?>"><?php echo esc_html( $term->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</section>
		<div class="actions">
			<button class="primary" type="submit" name="mcp_action" value="allow"><?php esc_html_e( 'Approve connection', 'itc-abilities-mcp' ); ?></button>
			<button type="submit" name="mcp_action" value="deny"><?php esc_html_e( 'Cancel', 'itc-abilities-mcp' ); ?></button>
		</div>
	</form>
</main>
</body>
</html>
