<?php /** @var callable $e @var string $version */
$lic = \Flow\Licence\Licence::current();
$licProblem = $lic?->problem();
?>
<footer class="admin-footer">FlowCMS v<?= $e($version) ?><?php if ($lic): ?> · <span class="lic-foot<?= $licProblem ? ' is-bad' : '' ?>"<?= $licProblem ? ' title="' . $e($licProblem) . '"' : '' ?>><?= $licProblem ? '⚠ ' : '' ?><?= $e($lic->label()) ?></span><?php endif ?></footer>
</div></div>
</body>
</html>
