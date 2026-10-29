<?php
/** @var string[] $categories @var array $tips @var array $posting
 *  @var string[] $checklist @var string[] $replies
 *  Marketing tips: the 18 tips as picture cards grouped by
 *  topic, then posting on WhatsApp and Facebook as one column of steps, a
 *  quick check and ready-made replies. One scrolling page, pictures above the
 *  words. Photos live in assets/marketing-photos/; a missing photo shows the
 *  tip's own drawing (app/Content/TipArt.php). */
use App\Content\MarketingGuide as Guide;
use App\Content\TipArt;

$photoDir = BASE_DIR . '/assets/marketing-photos/';
/** A picture slot: the photo when its file exists, otherwise the tip's own drawing. */
$picture = static function (string $file, string $alt, string $art, string $class = '') use ($photoDir): string {
    if ($file !== '' && is_file($photoDir . $file)) {
        return '<figure class="mk-photo ' . e($class) . '"><img src="' . e(asset('assets/marketing-photos/' . $file)) . '" alt="' . e($alt)
            . '" width="800" height="600" loading="lazy" decoding="async" /></figure>';
    }
    // The drawing only illustrates the title beside it, so screen readers skip it.
    return '<figure class="mk-photo mk-photo--empty ' . e($class) . '" aria-hidden="true">' . TipArt::svg($art) . '</figure>';
};
$byCategory = [];
foreach ($tips as $t) {
    $byCategory[$t['category']][] = $t;
}
?>
<h1 class="sr-only">Marketing tips</h1>

<!-- The tips, as picture cards grouped by topic -->
<?php foreach ($categories as $c): if (empty($byCategory[$c])) { continue; } ?>
  <section class="mk-section" id="<?= e(Guide::anchor($c)) ?>" aria-labelledby="<?= e(Guide::anchor($c)) ?>-title">
    <h2 class="mk-section__title" id="<?= e(Guide::anchor($c)) ?>-title"><?= e($c) ?></h2>
    <div class="mk-grid">
      <?php foreach ($byCategory[$c] as $t): ?>
        <article class="mk-card">
          <?= $picture(Guide::photo((int) $t['id']), (string) $t['alt'], 'tip-' . (int) $t['id']) ?>
          <div class="mk-card__body">
            <p class="mk-card__num">Tip <?= (int) $t['id'] ?></p>
            <h3 class="mk-card__title"><?= e($t['title']) ?></h3>
            <p class="mk-card__text"><?= e($t['body']) ?></p>
            <?php if (!empty($t['try'])): ?>
              <p class="mk-card__try"><strong>Try this today:</strong> <?= e($t['try']) ?></p>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

<!-- Posting on WhatsApp and Facebook: one column of steps -->
<section class="mk-section mk-posting" id="posting" aria-labelledby="posting-title">
  <h2 class="mk-section__title" id="posting-title">Posting on WhatsApp and Facebook</h2>
  <p class="mk-section__lead">Six steps that make a post sell. Each one comes with an example you can copy.</p>
  <ol class="mk-steps">
    <?php foreach ($posting as $i => $p): ?>
      <li class="mk-step">
        <?= $picture(Guide::postingPhoto($i), (string) $p['title'], 'post-' . ($i + 1), 'mk-step__photo') ?>
        <div class="mk-step__body">
          <p class="mk-step__num">Step <?= $i + 1 ?></p>
          <h3 class="mk-step__title"><?= e($p['title']) ?></h3>
          <p class="mk-step__text"><?= e($p['body']) ?></p>
          <?php if (!empty($p['example'])): ?>
            <p class="mk-step__example"><span>Example</span><?= e($p['example']) ?></p>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ol>

  <section class="mk-block" aria-labelledby="checklist-title">
    <h3 class="mk-block__title" id="checklist-title">Before you post: quick check</h3>
    <!-- Ticks stay on this device only; nothing is saved. -->
    <ul class="post-checklist">
      <?php foreach ($checklist as $item): ?>
        <li><label><input type="checkbox" /> <?= e($item) ?></label></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="mk-block" aria-labelledby="replies-title">
    <h3 class="mk-block__title" id="replies-title">Ready-made replies</h3>
    <p class="mk-block__lead">Copy one, fill in the blanks, and send it in WhatsApp or Messenger.</p>
    <ul class="quick-replies">
      <?php foreach ($replies as $r): ?>
        <li class="quick-reply">
          <span class="quick-reply__text"><?= e($r) ?></span>
          <button class="btn btn--ghost btn--sm quick-reply__copy" type="button">Copy</button>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
</section>

<script>
// "Copy" for ready-made replies (falls back to selecting the text).
document.querySelectorAll('.quick-reply__copy').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var textEl = btn.parentNode.querySelector('.quick-reply__text');
    var text = textEl.textContent;
    var done = function () { btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = 'Copy'; }, 2000); };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () { selectText(textEl); });
    } else {
      selectText(textEl);
      try { if (document.execCommand('copy')) done(); } catch (e) {}
    }
  });
});
function selectText(el) {
  var range = document.createRange(); range.selectNodeContents(el);
  var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range);
}
</script>
