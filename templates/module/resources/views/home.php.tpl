<div class="fichecenter">
	<div class="fichehalfleft">
		<div class="underbanner clearboth"></div>
		<h3><?= antonella_e($moduleName) ?></h3>
		<p><?= antonella_e($langs->trans('__MODULECLASS__Welcome')) ?></p>

		<?php if ($enabled): ?>
		<form method="post" action="<?= antonella_attr($actionUrl) ?>">
			<?= \Antonella\Dolibarr\Security\Security::tokenField() ?>
			<input type="hidden" name="route" value="/example">
			<table class="noborder centpercent">
				<tr class="liste_titre"><td colspan="2"><?= antonella_e($langs->trans('__MODULECLASS__ExampleForm')) ?></td></tr>
				<tr class="oddeven">
					<td><label for="example_message"><?= antonella_e($langs->trans('__MODULECLASS__Message')) ?></label></td>
					<td><input type="text" id="example_message" name="example_message" value="" maxlength="255"></td>
				</tr>
			</table>
			<br>
			<button type="submit" class="button"><?= antonella_e($langs->trans('Save')) ?></button>
		</form>
		<?php else: ?>
		<p class="opacitymedium"><?= antonella_e($langs->trans('__MODULECLASS__FeatureDisabled')) ?></p>
		<?php endif; ?>
	</div>
</div>
