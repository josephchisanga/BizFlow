<?php
/** The chosen custom range for a Period list. The calendar itself is the
 *  shared BizFlow calendar popup (assets/js/date-picker.js). Put inside the
 *  GET form. Expects $rpFrom and $rpTo ('YYYY-MM-DD' or ''). */
?>
<input type="hidden" name="from" value="<?= e($rpFrom ?? '') ?>" />
<input type="hidden" name="to" value="<?= e($rpTo ?? '') ?>" />
