<script src="<?= htmlspecialchars(app_url("vendor/bootstrap/bootstrap.bundle.min.js")) ?>"></script>
<script>
/* Double-submit guard. Document-level and bubble-phase, so it runs after any
   form-level handler; a page that cancelled the submit (index.php's confirm
   modal) is detected via defaultPrevented and left alone. */
document.addEventListener("submit", function(event){
    if(event.defaultPrevented){ return; }

    event.target.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function(button){
        button.disabled = true;
    });
});
</script>
<script>
/* Auto-dismiss flash alerts (Sprint 13, 29 Oct 2026): success flashes carry
   .alert-dismissible; error alerts (alert-danger, no dismiss button, house
   pattern) are deliberately NOT in scope and stay until dismissed by hand.
   The .fade class on every alert makes Alert.close() ride the existing
   150ms transition, so the alert fades rather than popping out. */
(function(){
    const ALERT_AUTO_DISMISS_MS = 5000;   /* the single tuning knob */

    document.addEventListener("DOMContentLoaded", function(){
        if(!window.bootstrap){ return; }

        document.querySelectorAll(".alert-dismissible").forEach(function(alertEl){
            setTimeout(function(){
                /* getOrCreateInstance is REQUIRED here: an alert that was
                   merely rendered never has an instance (Alert instantiates
                   lazily on dismiss clicks), so a getInstance+guard skips
                   every timer. Closing early is safe: close() removes the
                   node, so a late close() on the detached element is an
                   invisible no-op — nothing can be resurrected. */
                bootstrap.Alert.getOrCreateInstance(alertEl).close();
            }, ALERT_AUTO_DISMISS_MS);
        });
    });
})();
</script>
<script>
(function(){
    var storageKey = "jbudget.balanceVisibility.v2";
    var legacyStorageKey = "jbudget.balanceVisibility";
    var root = document.documentElement;
    var globalHidden = root.getAttribute("data-balance-privacy") === "hidden";
    var targetVisibility = {};
    var storageAvailable = true;
    var balances = document.querySelectorAll("[data-private-balance]");
    var toggles = document.querySelectorAll("[data-balance-privacy-toggle]");

    try{
        var storedState = window.localStorage.getItem(storageKey);
        if(storedState){
            var parsedState = JSON.parse(storedState);
            if(parsedState && typeof parsedState.globalHidden === "boolean"){
                globalHidden = parsedState.globalHidden;
                targetVisibility = parsedState.targets || {};
            }
        }
    }
    catch(error){
        storageAvailable = false;
    }

    function targetIsHidden(balance){
        var key = balance.getAttribute("data-privacy-key");
        return Object.prototype.hasOwnProperty.call(targetVisibility, key)
            ? targetVisibility[key] === true
            : globalHidden;
    }

    function scopedTargets(toggle){
        var scope = toggle.getAttribute("data-balance-scope");
        if(scope === "all"){
            return Array.from(balances);
        }
        if(scope === "group"){
            var group = toggle.getAttribute("data-balance-group");
            return Array.from(balances).filter(function(balance){
                return balance.getAttribute("data-privacy-group") === group;
            });
        }
        var target = toggle.getAttribute("data-balance-target");
        return Array.from(balances).filter(function(balance){
            return balance.getAttribute("data-privacy-key") === target;
        });
    }

    function render(){
        root.setAttribute("data-balance-privacy", globalHidden ? "hidden" : "visible");
        balances.forEach(function(balance){
            var hidden = targetIsHidden(balance);
            balance.textContent = hidden ? "₱•••••" : balance.getAttribute("data-balance-value");
            balance.setAttribute("data-privacy-ready", "true");
            if(hidden){
                balance.setAttribute("aria-label", "Balance hidden");
            }
            else{
                balance.removeAttribute("aria-label");
            }
        });

        toggles.forEach(function(toggle){
            var targets = scopedTargets(toggle);
            var hidden = targets.length > 0 && targets.every(targetIsHidden);
            var action = hidden ? "Show" : "Hide";
            var label = toggle.getAttribute("data-balance-label") || "balances";
            toggle.setAttribute("aria-pressed", String(hidden));
            toggle.setAttribute("aria-label", action + " " + label);
            toggle.setAttribute("title", action + " " + label);
            var eyeIcon = toggle.querySelector("[data-eye-icon]");
            var eyeOffIcon = toggle.querySelector("[data-eye-off-icon]");
            if(eyeIcon){ eyeIcon.hidden = hidden; }
            if(eyeOffIcon){ eyeOffIcon.hidden = !hidden; }
        });
    }

    function save(){
        if(!storageAvailable){ return; }
        try{
            window.localStorage.setItem(storageKey, JSON.stringify({
                globalHidden: globalHidden,
                targets: targetVisibility
            }));
            window.localStorage.setItem(legacyStorageKey, globalHidden ? "hidden" : "visible");
        }
        catch(error){
            storageAvailable = false;
        }
    }

    toggles.forEach(function(toggle){
        toggle.addEventListener("click", function(){
            var scope = toggle.getAttribute("data-balance-scope");
            var targets = scopedTargets(toggle);
            var nextHidden = !(targets.length > 0 && targets.every(targetIsHidden));

            if(scope === "all"){
                globalHidden = nextHidden;
                targetVisibility = {};
            }
            else{
                targets.forEach(function(target){
                    targetVisibility[target.getAttribute("data-privacy-key")] = nextHidden;
                });
            }

            render();
            save();
        });
    });

    render();
})();
</script>
</body>
</html>
