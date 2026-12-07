<?php
$privacyToggleScope = $privacyToggleScope ?? "all";
$privacyToggleGroup = $privacyToggleGroup ?? "";
$privacyToggleTarget = $privacyToggleTarget ?? "";
$privacyToggleLabel = $privacyToggleLabel ?? "all balances";
$privacyToggleAttributes = "";
if($privacyToggleGroup !== ""){
    $privacyToggleAttributes .= ' data-balance-group="' . htmlspecialchars($privacyToggleGroup, ENT_QUOTES) . '"';
}
if($privacyToggleTarget !== ""){
    $privacyToggleAttributes .= ' data-balance-target="' . htmlspecialchars($privacyToggleTarget, ENT_QUOTES) . '"';
}
?>
<button type="button" class="balance-privacy-toggle" data-balance-privacy-toggle
        data-balance-scope="<?= htmlspecialchars($privacyToggleScope, ENT_QUOTES) ?>"
        data-balance-label="<?= htmlspecialchars($privacyToggleLabel, ENT_QUOTES) ?>"<?= $privacyToggleAttributes ?>
        aria-label="Hide balances" aria-pressed="false" title="Hide balances">
    <svg data-eye-icon viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z"/>
        <circle cx="12" cy="12" r="2.5"/>
    </svg>
    <svg data-eye-off-icon viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
        <path d="M3 3l18 18"/>
        <path d="M10.6 6.2A10.7 10.7 0 0 1 12 6c6 0 9.5 6 9.5 6a15.7 15.7 0 0 1-3 3.5"/>
        <path d="M6.2 6.2C3.9 7.7 2.5 12 2.5 12s3.5 6 9.5 6c1 0 1.9-.2 2.8-.5"/>
        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
    </svg>
</button>
<?php
unset($privacyToggleScope, $privacyToggleGroup, $privacyToggleTarget, $privacyToggleLabel, $privacyToggleAttributes);
?>
