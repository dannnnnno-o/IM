<?php
try{
    require_once("./db.php");
    require_once("./model.php");
}
catch(PDOException $e){
    die("Connection failed: " . htmlspecialchars($e->getMessage()));
}

$user = get_user($pdo, 1);
$userId = (int) $user["id"];
$pageTitle = "Banks/Wallets";
$activePage = "wallets";

$wallets = get_wallets($pdo, $userId);
$errors = [];
$form = ["name" => "", "balance" => "", "edit_name" => "", "edit_id" => ""];
$reopenRenameModal = false;
$totalBalance = 0;
foreach($wallets as $wallet){
    $totalBalance += (int) $wallet["balance"];
}
$today = new DateTimeImmutable("today");
$todayStr = $today->format("Y-m-d");
[$weekStart, $weekEnd] = week_range($today);

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $action = trim($_POST["action"] ?? "add");

    if($action === "rename"){
        $form["edit_id"] = trim($_POST["wallet_id"] ?? "");
        $form["edit_name"] = trim($_POST["edit_name"] ?? "");
        $walletId = ctype_digit($form["edit_id"]) ? (int) $form["edit_id"] : 0;
        $result = rename_wallet($pdo, $walletId, $userId, $form["edit_name"]);
        if(!$result["ok"]){
            $errors[] = $result["error"];
            $reopenRenameModal = true;
        }
        else{
            header("Location: " . app_url("banks-wallets.php?saved=renamed"));
            exit;
        }
    }
    else{
        $form["name"] = trim($_POST["name"] ?? "");
        $form["balance"] = trim($_POST["balance"] ?? "");

        if($form["name"] === ""){
            $errors[] = "Wallet/bank name is required.";
        }
        elseif(mb_strlen($form["name"]) > MAX_WALLET_NAME_LENGTH){
            $errors[] = "Wallet/bank name must be " . MAX_WALLET_NAME_LENGTH . " characters or fewer.";
        }

        $initialBalance = null;
        if($form["balance"] === ""){
            $initialBalance = 0;
        }
        elseif(!ctype_digit($form["balance"]) || (int) $form["balance"] > MAX_AMOUNT){
            $errors[] = "Initial balance must be a whole number no greater than " . peso(MAX_AMOUNT) . ".";
        }
        else{
            $initialBalance = (int) $form["balance"];
        }

        if(empty($errors) && $initialBalance !== null){
            $result = create_wallet($pdo, $userId, $form["name"], $initialBalance);
            if(!$result["ok"]){
                $errors[] = $result["error"];
            }
            else{
                header("Location: " . app_url("banks-wallets.php?saved=wallet"));
                exit;
            }
        }
    }
}

$savedKind = trim($_GET["saved"] ?? "");
$saved = in_array($savedKind, ["wallet", "renamed"], true);
$wallets = get_wallets($pdo, $userId);

require_once("./partials/header.php");
require_once("./partials/sidebar.php");
?>

<main class="app-main">
    <header class="page-header">
        <div>
            <h1 class="h4 mb-1">Banks/Wallets</h1>
            <p class="text-muted mb-0">Manage multiple wallets and e-wallets.</p>
        </div>
    </header>

    <?php if($saved): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $savedKind === "renamed" ? "Wallet/Bank name updated." : "Wallet/Bank added." ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <section class="card balance-card mb-4">
        <div class="balance-main">
            <span class="balance-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 7a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2v1"/>
                    <path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H5a2 2 0 0 1-2-2z"/>
                    <circle cx="16.5" cy="13" r="1.1" fill="currentColor" stroke="none"/>
                </svg>
            </span>
            <div>
                <div class="text-muted small mb-2">Total Balance</div>
                <div class="balance-value-row">
                    <div class="balance-amount" data-private-balance
                         data-privacy-key="wallet-total"
                         data-balance-value="<?= htmlspecialchars(peso($totalBalance)) ?>"><?= peso($totalBalance) ?></div>
                    <?php
                        $privacyToggleScope = "all";
                        $privacyToggleLabel = "all wallet balances and summaries";
                    ?>
                    <?php require("./partials/balance-privacy-toggle.php"); ?>
                </div>
            </div>
        </div>
        <!-- <button type="button" class="btn btn-primary balance-cta" data-bs-toggle="modal" data-bs-target="#addWalletModal">Add Bank/Wallet</button> -->
    </section>
    <?php if(!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach($errors as $error): ?>
                <div><?= htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <?php foreach($wallets as $wallet): ?>
            <?php
                $walletId = (int) $wallet["id"];
                $walletPrivacyGroup = "wallet-" . $walletId;
                $todaySums = wallet_sums($pdo, $walletId, $userId, $todayStr, $todayStr);
                $weekSums = wallet_sums($pdo, $walletId, $userId, $weekStart, $weekEnd);
                $walletSummaryCards = [
                    ["key" => "today-income", "label" => "Today · Income", "value" => $todaySums["income"], "class" => "stat-income", "privacyLabel" => "today income"],
                    ["key" => "today-expense", "label" => "Today · Expense", "value" => $todaySums["expense"], "class" => "stat-expense", "privacyLabel" => "today expense"],
                    ["key" => "week-income", "label" => "This Week · Income", "value" => $weekSums["income"], "class" => "stat-income", "privacyLabel" => "this week income"],
                    ["key" => "week-expense", "label" => "This Week · Expense", "value" => $weekSums["expense"], "class" => "stat-expense", "privacyLabel" => "this week expense"],
                ];
            ?>
            <div class="col-12">
                <section class="card mb-2">
                    <div class="card-body">
                        <div class="d-flex align-items-start justify-content-between gap-3">
                            <div>
                                <h2 class="h5 mb-2"><?= htmlspecialchars($wallet["name"]) ?></h2>
                                <div class="tiny text-muted">Current Balance</div>
                                <div class="balance-value-row wallet-balance-row">
                                    <div class="h3 mb-0 balance-amount" data-private-balance
                                         data-privacy-key="<?= $walletPrivacyGroup ?>-balance"
                                         data-privacy-group="<?= $walletPrivacyGroup ?>"
                                         data-balance-value="<?= htmlspecialchars(peso((int) $wallet["balance"])) ?>"><?= peso((int) $wallet["balance"]) ?></div>
                                    <?php
                                        $privacyToggleScope = "group";
                                        $privacyToggleGroup = $walletPrivacyGroup;
                                        $privacyToggleLabel = $wallet["name"] . " wallet amounts";
                                    ?>
                                    <?php require("./partials/balance-privacy-toggle.php"); ?>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editWalletModal"
                                        data-wallet-id="<?= $walletId ?>" data-wallet-name="<?= htmlspecialchars($wallet["name"]) ?>">Edit</button>
                                <a class="btn btn-primary balance-cta" href="<?= htmlspecialchars(app_url("make-transactions.php?wallet=" . $walletId)) ?>">Make Transaction</a>
                            </div>
                        </div>
                    </div>
                </section>
                <div class="row g-3">
                    <?php foreach($walletSummaryCards as $summaryCard): ?>
                        <?php $summaryKey = $walletPrivacyGroup . "-" . $summaryCard["key"]; ?>
                        <div class="col-6 col-lg-3">
                            <div class="card wallet-summary-card p-3">
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="tiny text-muted"><?= $summaryCard["label"] ?></div>
                                    <?php
                                        $privacyToggleScope = "target";
                                        $privacyToggleTarget = $summaryKey;
                                        $privacyToggleLabel = $wallet["name"] . " " . $summaryCard["privacyLabel"];
                                    ?>
                                    <?php require("./partials/balance-privacy-toggle.php"); ?>
                                </div>
                                <div class="<?= $summaryCard["class"] ?> fw-semibold" data-private-balance
                                     data-privacy-key="<?= $summaryKey ?>"
                                     data-privacy-group="<?= $walletPrivacyGroup ?>"
                                     data-balance-value="<?= htmlspecialchars(peso((int) $summaryCard["value"])) ?>"><?= peso((int) $summaryCard["value"]) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="text-center">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addWalletModal">Add Bank/Wallet</button>
    </div>
</main>

<div class="modal fade" id="addWalletModal" tabindex="-1" aria-labelledby="addWalletLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="addWalletLabel">Add Bank/Wallet</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="<?= htmlspecialchars(app_url("banks-wallets.php")) ?>" novalidate>
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="mb-3">
                        <label class="form-label" for="walletName">Wallet/Bank Name</label>
                        <input class="form-control" id="walletName" name="name" maxlength="50"
                               placeholder="e.g. GCash E-Wallet, GoTyme Bank"
                               value="<?= htmlspecialchars($form["name"]) ?>" autocomplete="off">
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="walletBalance">Initial Balance</label>
                        <input class="form-control" id="walletBalance" name="balance" inputmode="numeric" maxlength="10"
                               placeholder="e.g. 0, 100, 2000"
                               value="<?= htmlspecialchars($form["balance"]) ?>" autocomplete="off">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Bank/Wallet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editWalletModal" tabindex="-1" aria-labelledby="editWalletLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="editWalletLabel">Edit Wallet/Bank Name</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="<?= htmlspecialchars(app_url("banks-wallets.php")) ?>" novalidate>
                <div class="modal-body">
                    <?php if($reopenRenameModal && !empty($errors)): ?>
                        <div class="alert alert-danger py-2" role="alert">
                            <?php foreach($errors as $error): ?>
                                <div><?= htmlspecialchars($error) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <input type="hidden" name="action" value="rename">
                    <input type="hidden" name="wallet_id" id="editWalletId" value="<?= htmlspecialchars($form["edit_id"]) ?>">
                    <div class="mb-3">
                        <label class="form-label" for="editWalletName">Wallet/Bank Name</label>
                        <input type="text" class="form-control" id="editWalletName" name="edit_name" maxlength="50"
                               value="<?= htmlspecialchars($form["edit_name"]) ?>" autocomplete="off">
                        <div class="form-text"><span id="editWalletNameCount">0</span>/50 characters</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Name</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function(){
    var modal = document.getElementById("editWalletModal");
    var idField = document.getElementById("editWalletId");
    var nameField = document.getElementById("editWalletName");
    var count = document.getElementById("editWalletNameCount");

    function syncCount(){
        if(count && nameField){
            count.textContent = Array.from(nameField.value).length;
        }
    }

    if(nameField){
        nameField.addEventListener("input", syncCount);
        syncCount();
    }

    if(modal){
        modal.addEventListener("show.bs.modal", function(event){
            var button = event.relatedTarget;
            if(!button){ return; }
            if(idField){ idField.value = button.getAttribute("data-wallet-id") || ""; }
            if(nameField){
                nameField.value = button.getAttribute("data-wallet-name") || "";
                syncCount();
                nameField.focus();
            }
        });
    }

    <?php if($reopenRenameModal): ?>
    document.addEventListener("DOMContentLoaded", function(){
        bootstrap.Modal.getOrCreateInstance(document.getElementById("editWalletModal")).show();
    });
    <?php endif; ?>
})();
</script>

<?php require_once("./partials/footer.php"); ?>
