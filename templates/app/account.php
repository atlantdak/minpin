<?php
/**
 * Sign in, new password and the like: one card with a form.
 *
 * @var array{title: string, intro?: string, notice?: ?array{string, string}, action?: string, fields?: list<array<string, mixed>>, hidden?: array<string, string>, remember?: bool, submit?: string, links?: array<array{string, string}>, button?: array{string, string}} $screen
 * @var string $nonce
 * @var \MinPin\WordPress\Admin\Standalone\StandalonePage $page
 */

declare(strict_types=1);

use MinPin\WordPress\Brand\Brand;

if (!defined('ABSPATH')) {
    exit;
}

[$minpin_notice_kind, $minpin_notice_text] = $screen['notice'] ?? ['', ''];
$minpin_fields = $screen['fields'] ?? [];
// The first field still to be filled in.
$minpin_focus = array_values(array_filter($minpin_fields, static fn (array $minpin_field): bool => empty($minpin_field['readonly']) && ($minpin_field['value'] ?? '') === ''))[0]['name'] ?? '';
$minpin_brand = Brand::current();
// The product itself stays behind the name of the site.
$minpin_name = $minpin_brand->name === Brand::NAME ? get_bloginfo('name') : $minpin_brand->name;
?>
<div class="minpin-app account">
	<main class="account__card">
		<div class="account__brand">
			<?php if ($minpin_brand->logo !== '') : ?>
				<img class="app-brand__logo" src="<?php echo esc_url($minpin_brand->logo); ?>" alt="<?php echo esc_attr($minpin_name); ?>">
			<?php else : ?>
				<img<?php echo $minpin_brand->icon === '' ? '' : ' class="brand-icon brand-icon--picture"'; ?> src="<?php echo esc_url($minpin_brand->hasMascot() ? plugins_url('assets/images/mascot/icon.svg', \MinPin\PLUGIN_FILE) : ($minpin_brand->icon ?: $minpin_brand->sign()), ['http', 'https', 'data']); ?>" alt="" width="44" height="44">
				<span><?php echo esc_html($minpin_name); ?></span>
			<?php endif; ?>
		</div>
		<h1 class="account__title"><?php echo esc_html($screen['title']); ?></h1>
		<?php if (($screen['intro'] ?? '') !== '') : ?>
			<p class="account__intro"><?php echo esc_html($screen['intro']); ?></p>
		<?php endif; ?>
		<?php if ($minpin_notice_text !== '') : ?>
			<p class="account__notice account__notice--<?php echo esc_attr($minpin_notice_kind); ?>" id="account-notice" role="<?php echo $minpin_notice_kind === 'error' ? 'alert' : 'status'; ?>"><?php echo esc_html($minpin_notice_text); ?></p>
		<?php endif; ?>

		<?php if (isset($screen['action'])) : ?>
			<form class="account__form" method="post" action="<?php echo esc_url($screen['action']); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
				<?php foreach ($screen['hidden'] ?? [] as $minpin_hidden_name => $minpin_value) : ?>
					<input type="hidden" name="<?php echo esc_attr($minpin_hidden_name); ?>" value="<?php echo esc_attr($minpin_value); ?>">
				<?php endforeach; ?>
				<?php foreach ($minpin_fields as $minpin_field) : ?>
					<?php
					$minpin_id = 'account-' . $minpin_field['name'];
					$minpin_described_by = trim((isset($minpin_field['help']) ? $minpin_id . '-help ' : '') . ($minpin_notice_kind === 'error' ? 'account-notice' : ''));
					?>
					<div class="field">
						<label class="field__label" for="<?php echo esc_attr($minpin_id); ?>"><?php echo esc_html($minpin_field['label']); ?></label>
						<div class="field__input-wrap">
							<input
								class="field__input"
								id="<?php echo esc_attr($minpin_id); ?>"
								name="<?php echo esc_attr($minpin_field['name']); ?>"
								type="<?php echo esc_attr($minpin_field['type']); ?>"
								value="<?php echo esc_attr($minpin_field['value'] ?? ''); ?>"
								autocomplete="<?php echo esc_attr($minpin_field['autocomplete']); ?>"
								autocapitalize="none"
								spellcheck="false"
								<?php echo $minpin_described_by === '' ? '' : 'aria-describedby="' . esc_attr($minpin_described_by) . '"'; ?>
								<?php echo empty($minpin_field['readonly']) ? 'required' : 'readonly'; ?>
								<?php echo $minpin_field['name'] === $minpin_focus ? 'autofocus' : ''; ?>
							>
							<?php if ($minpin_field['type'] === 'password') : ?>
								<button class="account__reveal" type="button" hidden aria-pressed="false" aria-controls="<?php echo esc_attr($minpin_id); ?>" aria-label="<?php esc_attr_e('Show the password', 'minpin'); ?>">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="account__reveal-off" d="M3 3l18 18"/></svg>
								</button>
							<?php endif; ?>
						</div>
						<?php if (isset($minpin_field['help'])) : ?>
							<span class="field__help" id="<?php echo esc_attr($minpin_id); ?>-help"><?php echo esc_html($minpin_field['help']); ?></span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				<?php if (!empty($screen['remember'])) : ?>
					<label class="account__remember"><input type="checkbox" name="rememberme" value="forever"> <?php esc_html_e('Keep me signed in', 'minpin'); ?></label>
				<?php endif; ?>
				<button class="btn btn--primary btn--lg account__submit" type="submit"><?php echo esc_html($screen['submit'] ?? ''); ?></button>
			</form>
		<?php endif; ?>
		<?php if (isset($screen['button'])) : ?>
			<a class="btn btn--primary btn--lg account__submit" href="<?php echo esc_url($screen['button'][0]); ?>"><?php echo esc_html($screen['button'][1]); ?></a>
		<?php endif; ?>

		<?php if (!empty($screen['links'])) : ?>
			<p class="account__links">
				<?php foreach ($screen['links'] as [$minpin_url, $minpin_label]) : ?>
					<a href="<?php echo esc_url($minpin_url); ?>"><?php echo esc_html($minpin_label); ?></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
	</main>
</div>
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A constant script.
echo $page->script('for (const button of document.querySelectorAll(\'.account__reveal\')) {
	const input = document.getElementById(button.getAttribute(\'aria-controls\'));
	button.hidden = false;
	button.addEventListener(\'click\', () => {
		const shown = input.type === \'password\';
		input.type = shown ? \'text\' : \'password\';
		button.setAttribute(\'aria-pressed\', String(shown));
	});
	input.form.addEventListener(\'submit\', () => { input.type = \'password\'; });
}');
