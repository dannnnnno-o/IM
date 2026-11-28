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
$defaultWalletId = isset($_GET["wallet"]) && ctype_digit((string) $_GET["wallet"])
    ? (int) $_GET["wallet"]
    : (count($wallets) > 0 ? (int) $wallets[0]["id"] : 0);

/* Sprint 14: every pickable category with its allowed modes ("expense" /
   "income" / "both"). Goal Investment is not in the map — system label,
   not pickable here. "Other" is pinned last in the picker (user rule). */
/* Sprint 14: every pickable category with its allowed modes ("expense" /
   "income" / "both"). Goal Investment is not in the map — system label,
   not pickable here. "Other" is pinned last in the picker (user rule). */
$categories = category_type_map($pdo, $userId);   /* name => allowed type */
$otherType = $categories["Other"] ?? CATEGORY_BOTH;
unset($categories["Other"]);
$categories["Other"] = $otherType;

$pageTitle = "Make Transaction";
$activePage = "update";

$errors = [];
$form = ["mode" => "income", "amount" => "", "category" => "", "comment" => "", "wallet" => (string) $defaultWalletId];

if($_SERVER["REQUEST_METHOD"] === "POST"){
    $form["mode"] = trim($_POST["mode"] ?? "");
    $form["amount"] = trim($_POST["amount"] ?? "");
    $form["category"] = trim($_POST["category"] ?? "");
    $form["comment"] = trim($_POST["comment"] ?? "");
    $form["wallet"] = trim($_POST["wallet"] ?? "");

    $walletId = ctype_digit($form["wallet"]) ? (int) $form["wallet"] : 0;
    $selectedWallet = $walletId > 0 ? get_wallet($pdo, $walletId, $userId) : null;
    if($selectedWallet === null){
        $errors[] = "Choose a valid wallet/bank.";
    }

    $mode = match($form["mode"]){
        "income" => "+",
        "expense" => "-",
        default => null,
    };

    if($mode === null){
        $form["mode"] = "income";
        $errors[] = "Choose a valid transaction mode.";
    }

    $amount = null;
    if($form["amount"] === ""){
        $errors[] = "Amount is required.";
    }
    elseif(strlen($form["amount"]) > 255){
        $errors[] = "Amount expression must be 255 characters or fewer.";
    }
    else{
        $amount = parse_amount_expression($form["amount"]);
        if($amount === null){
            $errors[] = "Enter a valid whole-number expression using +, -, *, and parentheses.";
        }
        elseif($amount <= 0){
            $errors[] = "Amount must be greater than zero.";
            $amount = null;
        }
        elseif($amount > MAX_AMOUNT){
            $errors[] = "Amount is too large.";
            $amount = null;
        }

        /* users.balance is int(11): an income that pushes it past MAX_AMOUNT
           makes the cached-balance UPDATE overflow and crash the page. */
        if($amount !== null && $mode === "+" && $selectedWallet !== null
           && $amount > MAX_AMOUNT - (int) $selectedWallet["balance"]){
            $errors[] = "Amount exceeds the balance cap.";
            $amount = null;
        }
    }

    /* Balance floor (27 Oct): an expense cannot exceed the money on hand —
       the balance is a cached sum and would render negative otherwise.
       Income is never floored; an amount error above already reported, so
       the floor stays silent ($amount is null only after an amount error). */
    if($mode === "-" && $amount !== null && $selectedWallet !== null
       && $amount > (int) $selectedWallet["balance"]){
        $errors[] = "You can spend at most " . peso((int) $selectedWallet["balance"]) . " from " . htmlspecialchars((string) $selectedWallet["name"]) . ".";
    }

    if($form["category"] === ""){
        $errors[] = "Category is required.";
    }
    else{
        /* Sprint 14: type-aware check — an unknown name and a known-but-
           wrong-mode one both land here. An invalid mode already erred
           above and commits the sticky value to income, so the fallback
           sign matches what the re-rendered form shows. */
        $categoryError = category_mode_error($pdo, $userId, $form["category"], $mode ?? "+");
        if($categoryError !== null){
            $errors[] = $categoryError;
        }
    }

    if(mb_strlen($form["comment"]) > 500){
        $errors[] = "Comment must be 500 characters or fewer.";
    }

    if(empty($errors) && $amount !== null){
        $comment = $form["comment"] !== "" ? $form["comment"] : null;
        // create_transaction($pdo, $mode, $amount, $form["category"], $comment, $userId, 0, $walletId);
        // header("Location: " . app_url("dashboard.php?saved=" . ($mode === "+" ? "income" : "expense")));
        // exit;
    }
}

require_once("./partials/header.php");
require_once("./partials/sidebar.php");
?>

<main class="app-main">
    <header class="page-header is-centered">
        <div>
            <h1 class="h4 mb-1">Make Transaction</h1>
            <p class="text-muted mb-0">Log an income or expense against your balance.</p>
        </div>
    </header>

    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-body p-4">

                    <?php if(!empty($errors)): ?>
                        <div class="alert alert-danger" role="alert">
                            <?php foreach($errors as $error): ?>
                                <div><?= htmlspecialchars($error) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="<?= htmlspecialchars(app_url("make-transactions.php")) ?>" novalidate>
                        <div class="mb-3">
                            <label class="form-label" for="wallet">Bank/Wallet</label>
                            <select class="form-select" id="wallet" name="wallet" required>
                                <option value="" disabled <?= $form["wallet"] === "" ? "selected" : "" ?>>Choose a bank or wallet&hellip;</option>
                                <?php foreach($wallets as $wallet): ?>
                                    <option value="<?= (int) $wallet["id"] ?>" <?= $form["wallet"] === (string) $wallet["id"] ? "selected" : "" ?>>
                                        <?= htmlspecialchars($wallet["name"]) ?> &middot; <?= peso((int) $wallet["balance"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="mode">Transaction Mode</label>
                            <select class="form-select" id="mode" name="mode">
                                <option value="income"  <?= $form["mode"] === "income"  ? "selected" : "" ?>>Income</option>
                                <option value="expense" <?= $form["mode"] === "expense" ? "selected" : "" ?>>Expense</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="amount">Amount</label>
                            <input type="text" inputmode="text" maxlength="255" class="form-control"
                                   id="amount" name="amount"
                                   placeholder="e.g. 123, 12+12*2 or (16+12)*2"
                                   value="<?= htmlspecialchars($form["amount"]) ?>"
                                   autocomplete="off">
                        </div>

                        <div class="mb-3">
                            <div class="d-flex align-items-center justify-content-between">
                                <label class="form-label" id="categoryLabel" for="category">Category (Income)</label>
                                <span class="d-flex align-items-center gap-3">
                                    <button type="button" class="btn-add-category" data-bs-toggle="modal" data-bs-target="#addCategoryModal">+ Add Category</button>
                                </span>
                            </div>
                            <select class="form-select" id="category" name="category" required>
                                <option value="" disabled <?= $form["category"] === "" ? "selected" : "" ?>>Choose a category&hellip;</option>
                                <?php foreach($categories as $categoryName => $categoryType): ?>
                                    <option value="<?= htmlspecialchars($categoryName) ?>"
                                        data-type="<?= $categoryType ?>"
                                        <?= $form["category"] === $categoryName ? "selected" : "" ?>>
                                        <?= htmlspecialchars($categoryName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label class="form-label" for="comment">Comment (Optional)</label>
                            <textarea class="form-control" style="resize: none;" rows="5" maxlength="500"
                                      id="comment" name="comment"
                                      placeholder="Add more detail about this transaction."><?= htmlspecialchars($form["comment"]) ?></textarea>
                            <div class="form-text"><span id="commentCount">0</span>/500 characters</div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Confirm Transaction</button>
                    </form>

                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="addCategoryLabel">Add Category</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="addCategoryForm" novalidate>
                        <div class="mb-3">
                            <label class="form-label" for="newCategoryName">Category Name</label>
                            <input type="text" autocomplete="off" class="form-control" id="newCategoryName"
                                   maxlength="30" placeholder="e.g. School, Savings, etc.">
                            <div class="form-text"><span id="newCategoryCount">0</span>/30 characters</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="newCategoryType">Type</label>
                            <select class="form-select" id="newCategoryType">
                                <option value="expense">Expense</option>
                                <option value="income">Income</option>
                                <option value="both">Both</option>
                            </select>
                            <div class="form-text">Controls which transaction modes can use this category.</div>
                        </div>
                        <div id="addCategoryError" class="alert alert-danger py-2 mb-0 d-none" role="alert"></div>
                        <a href="<?= htmlspecialchars(app_url("settings.php#manage-categories")) ?>" class="btn-add-category text-decoration-none">Manage Categories</a>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveCategory">Save</button>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
(function(){
    var box = document.getElementById("comment");
    var count = document.getElementById("commentCount");
    if(box && count){
        function sync(){
            count.textContent = Array.from(box.value).length;
        }

        box.addEventListener("input", sync);
        sync();
    }

    var nameBox = document.getElementById("newCategoryName");
    var nameCount = document.getElementById("newCategoryCount");
    if(nameBox && nameCount){
        function syncName(){
            nameCount.textContent = Array.from(nameBox.value).length;
        }

        nameBox.addEventListener("input", syncName);
        syncName();
    }

    var addForm = document.getElementById("addCategoryForm");
    var saveButton = document.getElementById("saveCategory");
    var errorBox = document.getElementById("addCategoryError");
    var modalEl = document.getElementById("addCategoryModal");
    var categorySelect = document.getElementById("category");
    var modeSelect = document.getElementById("mode");
    var newTypeSelect = document.getElementById("newCategoryType");
    var categoryLabel = document.getElementById("categoryLabel");

    /* Sprint 14: the picker only shows categories whose type allows the
       selected transaction mode ("both" ones always). A stale selection
       goes back to the placeholder instead of silently swapping, and the
       server re-checks the pair on POST, so this is UX only. */
    function applyModeFilter(){
        var transactionKind = modeSelect.value === "expense" ? "expense" : "income";

        if(categoryLabel){
            categoryLabel.textContent = "Category (" + (transactionKind === "expense" ? "Expense" : "Income") + ")";
        }

        for(var i = 0; i < categorySelect.options.length; i++){
            var option = categorySelect.options[i];
            var optionType = option.getAttribute("data-type");

            if(optionType !== null){
                option.hidden = !(optionType === "both" || optionType === transactionKind);
            }
        }

        var selected = categorySelect.selectedOptions[0];
        if(selected && selected.hidden){
            categorySelect.value = "";   /* back to the placeholder */
        }
    }

    modeSelect.addEventListener("change", applyModeFilter);
    applyModeFilter();

    if(addForm){
        addForm.addEventListener("submit", function(event){
            event.preventDefault();
            saveButton.click();
        });
    }

    /* The modal's Type field defaults to the transaction mode that is
       selected on the form when it opens (decision: default to mode,
       still switchable to Both). Fires at click time, when the bundle
       behind show.bs.modal is already loaded. */
    if(modalEl && newTypeSelect){
        modalEl.addEventListener("show.bs.modal", function(){
            newTypeSelect.value = (modeSelect && modeSelect.value === "expense") ? "expense" : "income";
        });
    }

    if(saveButton && errorBox && modalEl && categorySelect){
        function showAddError(message){
            errorBox.textContent = message;
            errorBox.classList.remove("d-none");
        }

        saveButton.addEventListener("click", function(){
            var name = nameBox.value.trim();
            if(name === ""){
                showAddError("Category name is required.");
                return;
            }

            saveButton.disabled = true;
            errorBox.classList.add("d-none");

            var payload = new FormData();
            payload.append("name", name);
            if(newTypeSelect){
                payload.append("type", newTypeSelect.value);
            }

            fetch(<?= json_encode(app_url("categories.php")) ?>, { method: "POST", body: payload })
                .then(function(response){
                    return response.json().then(function(data){
                        return { status: response.status, data: data };
                    });
                })
                .then(function(result){
                    if(!result.data || result.data.ok !== true){
                        showAddError((result.data && result.data.error) || "Could not add the category.");
                        return;
                    }

                    var lower = name.toLowerCase();
                    var existing = null;
                    for(var i = 0; i < categorySelect.options.length; i++){
                        if(categorySelect.options[i].value.toLowerCase() === lower){
                            existing = categorySelect.options[i];
                            break;
                        }
                    }

                    if(!existing){
                        existing = new Option(name, name);
                        existing.setAttribute("data-type", (newTypeSelect && newTypeSelect.value) || "both");
                        categorySelect.add(existing);
                    }

                    /* Re-filter first so a newly typed category lands only
                       when it is legal for the current mode; otherwise the
                       placeholder stays (server would reject the POST). */
                    applyModeFilter();
                    if(existing.hidden){
                        categorySelect.value = "";
                    }
                    else{
                        existing.selected = true;
                    }

                    nameBox.value = "";
                    nameCount.textContent = "0";

                    var modal = bootstrap.Modal.getInstance(modalEl);
                    if(modal){
                        modal.hide();
                    }
                })
                .catch(function(){
                    showAddError("Could not reach the server. Try again.");
                })
                .finally(function(){
                    saveButton.disabled = false;
                });
        });
    }
})();
</script>

<?php require_once("./partials/footer.php"); ?>