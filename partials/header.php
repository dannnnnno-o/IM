<?php
/* Cache-busting for global.css: bump on every stylesheet change. */
define("CSS_VERSION", "20261129-2");

$pageTitle = $pageTitle ?? 'J-Budget';
$activePage = $activePage ?? '';
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?> &middot; J-Budget</title>
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url("vendor/bootstrap/bootstrap.min.css")) ?>">
    <!-- Bump CSS_VERSION whenever styles/global.css changes; forces cached
         browsers to refetch (no hard refresh needed). -->
    <link rel="stylesheet" href="<?= htmlspecialchars(app_url("styles/global.css")) ?>?v=<?= CSS_VERSION ?>">
    <script>
    (function(){
        try{
            var rawState = window.localStorage.getItem("jbudget.balanceVisibility.v2");
            var state = rawState ? JSON.parse(rawState) : null;
            var legacyState = rawState ? null : window.localStorage.getItem("jbudget.balanceVisibility");
            var hidden = state && typeof state.globalHidden === "boolean"
                ? state.globalHidden
                : legacyState === "hidden";
            document.documentElement.setAttribute(
                "data-balance-privacy",
                hidden ? "hidden" : "visible"
            );

            var hiddenKeys = state && state.targets ? Object.keys(state.targets).filter(function(key){
                return state.targets[key] === true && /^[a-z0-9-]+$/.test(key);
            }) : [];
            if(hiddenKeys.length > 0){
                var style = document.createElement("style");
                style.textContent = hiddenKeys.map(function(key){
                    var selector = 'html[data-balance-privacy="visible"] [data-private-balance][data-privacy-key="' + key + '"]:not([data-privacy-ready="true"])';
                    return selector + '{position:relative;color:transparent!important;}' +
                        selector + '::after{position:absolute;inset:0;color:var(--balance-accent);content:"₱•••••";white-space:nowrap;}';
                }).join("");
                document.head.appendChild(style);
            }
        }
        catch(error){
            document.documentElement.setAttribute("data-balance-privacy", "visible");
        }
    })();
    </script>
</head>
<body class="d-flex min-vh-100">