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
$wallets = get_wallets($pdo, $userId);
$pageTitle = "Money Transfer";
$activePage = "transfer";
$errors = [];
$form = ["source" => "", "destination" => "", "amount" => "", "fee" => "0", "comment" => ""];

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $form["source"] = trim($_POST["source"] ?? "");
    $form["destination"] = trim($_POST["destination"] ?? "");
    $form["amount"] = trim($_POST["amount"] ?? "");
    $form["fee"] = trim($_POST["fee"] ?? "");
    $form["comment"] = trim($_POST["comment"] ?? "");

    $sourceId = ctype_digit($form["source"]) ? (int) $form["source"] : 0;
    $destinationId = ctype_digit($form["destination"]) ? (int) $form["destination"] : 0;
    $amount = ctype_digit($form["amount"]) ? (int) $form["amount"] : 0;
    $fee = $form["fee"] === "" ? 0 : (ctype_digit($form["fee"]) ? (int) $form["fee"] : -1);

    if($amount <= 0 || $amount > MAX_AMOUNT){
        $errors[] = "Enter a valid whole-number transfer amount.";
    }
    if($fee < 0 || $fee > MAX_AMOUNT){
        $errors[] = "Fee must be zero or a positive whole number.";
    }
    if(mb_strlen($form["comment"]) > 500){
        $errors[] = "Comment must be 500 characters or fewer.";
    }

    if(empty($errors)){
        $result = create_wallet_transfer(
            $pdo,
            $userId,
            $sourceId,
            $destinationId,
            $amount,
            $fee,
            $form["comment"] === "" ? null : $form["comment"]
        );
        if(!$result["ok"]){
            $errors[] = $result["error"];
        }
        else{
            header("Location: " . app_url("money-transfer.php?saved=transfer"));
            exit;
        }
    }
}

$saved = trim($_GET["saved"] ?? "") === "transfer";

require_once("./partials/header.php");
require_once("./partials/sidebar.php");
?>

<main class="app-main">
    <header class="page-header is-centered">
        <div>
            <h1 class="h4 mb-1">Money Transfer</h1>
            <p class="text-muted mb-0">Move money from one wallet to another.</p>
        </div>
    </header>

    <div class="row justify-content-center">
        <div class="col-lg-6">
            <?php if($saved): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    Money transfer recorded.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if(!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <?php foreach($errors as $error): ?>
                        <div><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body p-4">
                    <form method="post" action="<?= htmlspecialchars(app_url("money-transfer.php")) ?>" novalidate>
                        <div class="mb-3">
                            <label class="form-label" for="source">From</label>
                            <select class="form-select" id="source" name="source" required>
                                <option value="" disabled <?= $form["source"] === "" ? "selected" : "" ?>>Choose a source wallet&hellip;</option>
                                <?php foreach($wallets as $wallet): ?>
                                    <option value="<?= (int) $wallet["id"] ?>" <?= $form["source"] === (string) $wallet["id"] ? "selected" : "" ?>>
                                        <?= htmlspecialchars($wallet["name"]) ?> &middot; <?= peso((int) $wallet["balance"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="destination">To</label>
                            <select class="form-select" id="destination" name="destination" required>
                                <option value="" disabled <?= $form["destination"] === "" ? "selected" : "" ?>>Choose a destination wallet&hellip;</option>
                                <?php foreach($wallets as $wallet): ?>
                                    <option value="<?= (int) $wallet["id"] ?>" <?= $form["destination"] === (string) $wallet["id"] ? "selected" : "" ?>>
                                        <?= htmlspecialchars($wallet["name"]) ?> &middot; <?= peso((int) $wallet["balance"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="transferAmount">Amount</label>
                            <input class="form-control" id="transferAmount" name="amount" inputmode="numeric" maxlength="10"
                                   value="<?= htmlspecialchars($form["amount"]) ?>" autocomplete="off"
                                   placeholder="e.g. 123">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="transferFee">Fee (Optional)</label>
                            <input class="form-control" id="transferFee" name="fee" inputmode="numeric" maxlength="10"
                                   value="<?= htmlspecialchars($form["fee"]) ?>" autocomplete="off"
                                   placeholder="0">
                            <div class="form-text">The fee is charged to the source wallet and recorded as an expense.</div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="transferComment">Comment (Optional)</label>
                            <textarea class="form-control" id="transferComment" name="comment" rows="4" maxlength="500"
                                      placeholder="Add more detail about this transfer."><?= htmlspecialchars($form["comment"]) ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Confirm Transfer</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once("./partials/footer.php"); ?>
