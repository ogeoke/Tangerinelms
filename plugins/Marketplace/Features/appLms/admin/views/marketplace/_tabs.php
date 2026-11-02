<?php
/*
 * The tabs of the Content Marketplace and the message of the last action. Include it with $tab set to the open tab (free, partner, orders, library, sites)
 * and, when there is one, $flash (['ok' => bool, 'message' => string]).
 */
$tab = $tab ?? 'free';
$tabs = [
    'free' => ['index.php?r=alms/marketplace/free', 'Free courses by Tangerine365'],
    'partner' => ['index.php?r=alms/marketplace/show', 'Partner catalogue'],
    'orders' => ['index.php?r=alms/marketplace/orders', 'My requests'],
];
if (\Plugin\Marketplace\Support\Settings::publisher()) {
    $tabs['library'] = ['index.php?r=alms/marketplace/library', 'Free course library (publish)'];
    $tabs['sites'] = ['index.php?r=alms/marketplace/sites', 'Client sites'];
}
?>
<nav class="mp-tabs" aria-label="Content Marketplace">
    <?php foreach ($tabs as $key => $t) { ?>
        <a href="<?php echo $t[0]; ?>" class="<?php echo $tab === $key ? 'is-active' : ''; ?>"><?php echo htmlspecialchars($t[1], ENT_QUOTES); ?></a>
    <?php } ?>
</nav>
<?php if (!empty($flash)) { ?>
    <div class="mp-flash <?php echo !empty($flash['ok']) ? '' : 'is-error'; ?>" role="status"><?php echo htmlspecialchars((string) $flash['message'], ENT_QUOTES); ?></div>
<?php } ?>
