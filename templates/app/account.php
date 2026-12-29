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

[$noticeKind, $noticeText] = $screen['notice'] ?? ['', ''];
$fields = $screen['fields'] ?? [];
// The first field still to be filled in.
$focus = array_values(array_filter($fields, static fn (array $field): bool => empty($field['readonly']) && ($field['value'] ?? '') === ''))[0]['name'] ?? '';
$brand = Brand::current();
// The product itself stays behind the name of the site.
$name = $brand->name === Brand::NAME ? get_bloginfo('name') : $brand->name;
?>
<div class="minpin-app account">
	<main class="account__card">
		<div class="account__brand">
			<?php if ($brand->logo !== '') : ?>
				<img class="app-brand__logo" src="<?php echo esc_url($brand->logo); ?>" alt="<?php echo esc_attr($name); ?>">
			<?php else : ?>
				<img<?php echo $brand->icon === '' ? '' : ' class="brand-icon brand-icon--picture"'; ?> src="<?php echo esc_url($brand->hasMascot() ? plugins_url('assets/images/mascot/icon.svg', \MinPin\PLUGIN_FILE) : ($brand->icon ?: $brand->sign()), ['http', 'https', 'data']); ?>" alt="" width="44" height="44">
				<span><?php echo esc_html($name); ?></span>
			<?php endif; ?>
		</div>
		<h1 class="account__title"><?php echo esc_html($screen['title']); ?></h1>
		<?php if (($screen['intro'] ?? '') !== '') : ?>
			<p class="account__intro"><?php echo esc_html($screen['intro']); ?></p>
		<?php endif; ?>
		<?php if ($noticeText !== '') : ?>
			<p class="account__notice account__notice--<?php echo esc_attr($noticeKind); ?>" id="account-notice" role="<?php echo $noticeKind === 'error' ? 'alert' : 'status'; ?>"><?php echo esc_html($noticeText); ?></p>
		<?php endif; ?>

		<?php if (isset($screen['action'])) : ?>
			<form class="account__form" method="post" action="<?php echo esc_url($screen['action']); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
				<?php foreach ($screen['hidden'] ?? [] as $name => $value) : ?>
					<input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
				<?php endforeach; ?>
				<?php foreach ($fields as $field) : ?>
					<?php
					$id = 'account-' . $field['name'];
					$describedBy = trim((isset($field['help']) ? $id . '-help ' : '') . ($noticeKind === 'error' ? 'account-notice' : ''));
					?>
					<div class="field">
						<label class="field__label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($field['label']); ?></label>
						<div class="field__input-wrap">
							<input
								class="field__input"
								id="<?php echo esc_attr($id); ?>"
								name="<?php echo esc_attr($field['name']); ?>"
								type="<?php echo esc_attr($field['type']); ?>"
								value="<?php echo esc_attr($field['value'] ?? ''); ?>"
								autocomplete="<?php echo esc_attr($field['autocomplete']); ?>"
								autocapitalize="none"
								spellcheck="false"
								<?php echo $describedBy === '' ? '' : 'aria-describedby="' . esc_attr($describedBy) . '"'; ?>
								<?php echo empty($field['readonly']) ? 'required' : 'readonly'; ?>
								<?php echo $field['name'] === $focus ? 'autofocus' : ''; ?>
							>
							<?php if ($field['type'] === 'password') : ?>
								<button class="account__reveal" type="button" hidden aria-pressed="false" aria-controls="<?php echo esc_attr($id); ?>" aria-label="<?php esc_attr_e('Show the password', 'minpin'); ?>">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="account__reveal-off" d="M3 3l18 18"/></svg>
								</button>
							<?php endif; ?>
						</div>
						<?php if (isset($field['help'])) : ?>
							<span class="field__help" id="<?php echo esc_attr($id); ?>-help"><?php echo esc_html($field['help']); ?></span>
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
				<?php foreach ($screen['links'] as [$url, $label]) : ?>
					<a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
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
