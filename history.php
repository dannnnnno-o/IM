<?php
try{
    require_once("./db.php");
    require_once("./model.php");
}
catch(PDOException $e){
    die("Connection failed: " . htmlspecialchars($e->getMessage()));
}

$today = new DateTimeImmutable("today");
$user = get_user($pdo, 1);
$userId = (int) $user["id"];

$pageTitle = "Transaction History";
$activePage = "history";

$perPage = 10;
$walletInput = trim($_GET["wallet"] ?? "all");
$walletId = ctype_digit($walletInput) ? (int) $walletInput : 0;
$wallets = get_wallets($pdo, $userId);

$typeInput = trim($_GET["type"] ?? "all");
if(!in_array($typeInput, ["all", "income", "expense", "goal", "transfer"], true)){
    $typeInput = "all";
}

/* "goal" is orthogonal to direction: both invest (-) and take back (+) rows. */
$goalOnly = $typeInput === "goal";

$mode = match($typeInput){
    "income" => "+",
    "expense" => "-",
    "transfer" => "transfer",
    default => "",
};

/* Category choices follow the selected Type; an incompatible category from
   an edited URL is treated as All Categories. */
$categoryOptions = get_history_categories($pdo, $userId, $typeInput, $mode, $goalOnly);
$categoryInput = trim($_GET["category"] ?? "");
if($categoryInput !== "" && !in_array($categoryInput, $categoryOptions, true)){
    $categoryInput = "";
}
$categoryLabel = $categoryInput === "" ? "All Categories" : $categoryInput;

/* Shared Daily/Weekly/Monthly/All-Time period picker (same component as
   Summary). "all" = unbounded, which is History's default view. */
$period = resolve_period($pdo, $_GET, $today, ["allowAll" => true]);
$errors = $period["errors"];
$hasErrors = !empty($errors);

if($hasErrors){
    $total = 0;
    $totalPages = 1;
    $page = 1;
    $offset = 0;
    $rows = [];
}
else{
    $total = count_filtered_transactions($pdo, $mode, $period["start"], $period["end"], $goalOnly, $walletId, $categoryInput);
    $totalPages = max(1, (int) ceil($total / $perPage));

    $page = (int) ($_GET["page"] ?? 1);
    $page = max(1, min($page, $totalPages));

    $offset = ($page - 1) * $perPage;
    $rows = get_filtered_transactions($pdo, $mode, $period["start"], $period["end"], $perPage, $offset, $goalOnly, $walletId, $categoryInput);
}

$countLabel = $typeInput === "all"
    ? $total . " transaction" . ($total === 1 ? "" : "s")
    : $total . " " . $typeInput . " record" . ($total === 1 ? "" : "s");

/* Pagination and picker links carry the full period + filter state. */
$historyBase = array_filter(array_merge($period["state"], [
    "type" => $typeInput,
    "wallet" => $walletId > 0 ? (string) $walletId : "all",
    "category" => $categoryInput,
]));

function history_url(array $overrides, array $base){
    $query = array_merge($base, $overrides);
    return app_url("history.php") . "?" . http_build_query($query);
}

$periodConfig = [
    "action" => app_url("history.php"),
    "allowAllTime" => true,
    "allTimeActive" => $period["view"] === "all",
    "extraHidden" => [
        "type" => $typeInput,
        "wallet" => $walletId > 0 ? (string) $walletId : "all",
        "category" => $categoryInput,
    ],
];

require_once("./partials/header.php");
require_once("./partials/sidebar.php");
?>

<main class="app-main">
    <header class="page-header">
        <div>
            <h1 class="h4 mb-1">Transaction History</h1>
            <p class="text-muted mb-0"><?= $countLabel ?> found</p>
        </div>
    </header>

    <div class="card">
        <div class="card-body">

            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4">
                <?php require_once("./partials/period-picker.php"); ?>

                <div class="d-flex flex-wrap align-items-center gap-2">
                <form method="get" action="<?= htmlspecialchars(app_url("history.php")) ?>" id="walletForm" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="view" value="<?= htmlspecialchars($period["state"]["view"]) ?>">
                    <?php foreach(array_filter(array_diff_key($period["state"], ["view" => true])) as $stateName => $stateValue): ?>
                        <input type="hidden" name="<?= htmlspecialchars($stateName) ?>" value="<?= htmlspecialchars($stateValue) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($typeInput) ?>">
                    <input type="hidden" name="category" value="<?= htmlspecialchars($categoryInput) ?>">
                    <label class="form-label mb-0 me-1" for="wallet">Bank/Wallet</label>
                    <select class="form-select form-select-sm w-auto" id="wallet" name="wallet">
                        <option value="all" <?= $walletId === 0 ? "selected" : "" ?>>All</option>
                        <?php foreach($wallets as $wallet): ?>
                            <option value="<?= (int) $wallet["id"] ?>" <?= $walletId === (int) $wallet["id"] ? "selected" : "" ?>>
                                <?= htmlspecialchars($wallet["name"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <form method="get" action="<?= htmlspecialchars(app_url("history.php")) ?>" id="typeForm" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="view" value="<?= htmlspecialchars($period["state"]["view"]) ?>">
                    <?php foreach(array_filter(array_diff_key($period["state"], ["view" => true])) as $stateName => $stateValue): ?>
                        <input type="hidden" name="<?= htmlspecialchars($stateName) ?>" value="<?= htmlspecialchars($stateValue) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="wallet" value="<?= $walletId > 0 ? (int) $walletId : "all" ?>">
                    <input type="hidden" name="category" value="<?= htmlspecialchars($categoryInput) ?>">
                    <label class="form-label mb-0 me-1" for="type">Type</label>
                    <select class="form-select form-select-sm w-auto" id="type" name="type">
                        <option value="all"     <?= $typeInput === "all"     ? "selected" : "" ?>>All Types</option>
                        <option value="income"  <?= $typeInput === "income"  ? "selected" : "" ?>>Income</option>
                        <option value="expense" <?= $typeInput === "expense" ? "selected" : "" ?>>Expense</option>
                        <option value="goal" <?= $typeInput === "goal" ? "selected" : "" ?>>Goal</option>
                        <option value="transfer" <?= $typeInput === "transfer" ? "selected" : "" ?>>Transfer</option>
                    </select>
                </form>
                <form method="get" action="<?= htmlspecialchars(app_url("history.php")) ?>" id="categoryForm" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="view" value="<?= htmlspecialchars($period["state"]["view"]) ?>">
                    <?php foreach(array_filter(array_diff_key($period["state"], ["view" => true])) as $stateName => $stateValue): ?>
                        <input type="hidden" name="<?= htmlspecialchars($stateName) ?>" value="<?= htmlspecialchars($stateValue) ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="type" value="<?= htmlspecialchars($typeInput) ?>">
                    <input type="hidden" name="wallet" value="<?= $walletId > 0 ? (int) $walletId : "all" ?>">
                    <label class="form-label mb-0 me-1" id="categoryLabel">Category</label>
                    <div class="dropdown">
                        <input type="hidden" name="category" id="categoryInput" value="<?= htmlspecialchars($categoryInput) ?>">
                        <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle"
                                id="categoryButton" data-bs-toggle="dropdown" aria-expanded="false"
                                aria-labelledby="categoryLabel categoryButton">
                            <span id="categoryButtonText"><?= htmlspecialchars($categoryLabel) ?></span>
                        </button>
                        <div class="dropdown-menu p-0" aria-labelledby="categoryButton">
                            <div id="categoryOptions">
                                <button type="button" class="dropdown-item" data-category="">All Categories</button>
                                <?php foreach($categoryOptions as $categoryOption): ?>
                                    <button type="button" class="dropdown-item" data-category="<?= htmlspecialchars($categoryOption) ?>">
                                        <?= htmlspecialchars($categoryOption) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <div class="dropdown-divider m-0"></div>
                            <div class="d-flex align-items-center justify-content-between gap-2 px-2 py-1"
                                 id="categoryPager" hidden>
                                <button type="button" class="btn btn-sm btn-link p-0" id="categoryPrev">Prev</button>
                                <span class="small text-muted text-nowrap" id="categoryPageInfo"></span>
                                <button type="button" class="btn btn-sm btn-link p-0" id="categoryNext">Next</button>
                            </div>
                        </div>
                    </div>
                </form>
                </div>
            </div>

            <?php if(!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <?php foreach($errors as $error): ?>
                        <div><?= htmlspecialchars($error) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if($hasErrors): ?>
                <p class="text-muted mb-0">Adjust the filters above.</p>
            <?php elseif(empty($rows)): ?>
                <p class="text-muted mb-0">No records match this filter.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Category</th>
                                <th>Bank/Wallet</th>
                                <th>Type</th>
                                <th class="text-end">Amount</th>
                                <th><span class="visually-hidden">Comment</span></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach($rows as $txn): ?>
                            <?php
                                $isIncome = mode_is_income($txn["mode"]);
                                $comment = trim((string) ($txn["comment"] ?? ""));
                                $hasComment = $comment !== "";
                                $commentId = "comment-" . (int) $txn["id"];
                            ?>
                            <tr>
                                <td class="col-date"><?= htmlspecialchars($txn["date"]) ?></td>
                                <td><?= htmlspecialchars($txn["category"]) ?></td>
                                <td><?= htmlspecialchars((string) ($txn["wallet_name"] ?? "—")) ?></td>
                                <td class="<?= $isIncome ? "stat-income" : "stat-expense" ?>">
                                    <?= mode_label($txn["mode"]) ?>
                                </td>
                                <td class="text-end fw-semibold <?= $isIncome ? "stat-income" : "stat-expense" ?>">
                                    <?= peso($txn["amount"]) ?>
                                </td>
                                <td class="text-end">
                                    <?php if($hasComment): ?>
                                        <button type="button" class="comment-toggle"
                                                aria-expanded="<?= $goalOnly ? "true" : "false" ?>"
                                                aria-controls="<?= $commentId ?>" aria-label="Toggle comment">
                                            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor"
                                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M4 6l4 4 4-4"/>
                                            </svg>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php if($hasComment): ?>
                                <tr class="comment-row" id="<?= $commentId ?>"
                                    <?= $goalOnly ? "" : "hidden" ?>>
                                    <td colspan="6" class="comment-cell"><?= htmlspecialchars($comment) ?></td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if($totalPages > 1): ?>
                    <nav class="mt-4 d-flex justify-content-center">
                        <ul class="pagination mb-0">
                            <li class="page-item <?= $page <= 1 ? "disabled" : "" ?>">
                                <a class="page-link" href="<?= htmlspecialchars(history_url(["page" => $page - 1], $historyBase)) ?>">Prev</a>
                            </li>
                            <?php for($i = 1; $i <= $totalPages; $i++): ?>
                                <li class="page-item <?= $i === $page ? "active" : "" ?>">
                                    <a class="page-link" href="<?= htmlspecialchars(history_url(["page" => $i], $historyBase)) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?= $page >= $totalPages ? "disabled" : "" ?>">
                                <a class="page-link" href="<?= htmlspecialchars(history_url(["page" => $page + 1], $historyBase)) ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>

        </div>
    </div>
</main>

<script>
(function(){
    var form = document.getElementById("typeForm");
    if(form){
        var type = document.getElementById("type");
        if(type){
            type.addEventListener("change", function(){
                var categoryField = document.getElementById("categoryInput");
                if(categoryField) categoryField.value = "";
                form.submit();
            });
        }
    }

    var walletForm = document.getElementById("walletForm");
    if(walletForm){
        var walletSelect = document.getElementById("wallet");
        if(walletSelect){
            walletSelect.addEventListener("change", function(){
                walletForm.submit();
            });
        }
    }

    var categoryForm = document.getElementById("categoryForm");
    var categoryInput = document.getElementById("categoryInput");
    if(categoryForm && categoryInput){
        var categoryButton = document.getElementById("categoryButton");
        var categoryItems = Array.prototype.slice.call(
            document.querySelectorAll("#categoryOptions [data-category]")
        );
        var categoryPager = document.getElementById("categoryPager");
        var categoryPrev = document.getElementById("categoryPrev");
        var categoryNext = document.getElementById("categoryNext");
        var categoryPageInfo = document.getElementById("categoryPageInfo");
        var categoryPageSize = 10;
        var categoryPage = 0;

        var renderCategoryPage = function(){
            var totalPages = Math.max(1, Math.ceil(categoryItems.length / categoryPageSize));
            categoryPage = Math.max(0, Math.min(categoryPage, totalPages - 1));

            categoryItems.forEach(function(item, index){
                var visible = index >= categoryPage * categoryPageSize
                    && index < (categoryPage + 1) * categoryPageSize;
                item.hidden = !visible;
                item.style.display = visible ? "" : "none";

                var selected = item.getAttribute("data-category") === categoryInput.value;
                item.classList.toggle("active", selected);
                if(selected){
                    item.setAttribute("aria-current", "true");
                }
                else{
                    item.removeAttribute("aria-current");
                }
            });

            if(categoryPager) categoryPager.hidden = totalPages <= 1;
            if(categoryPageInfo) categoryPageInfo.textContent = "Page " + (categoryPage + 1) + " of " + totalPages;
            if(categoryPrev) categoryPrev.disabled = categoryPage === 0;
            if(categoryNext) categoryNext.disabled = categoryPage >= totalPages - 1;
        };

        categoryItems.forEach(function(item){
            item.addEventListener("click", function(){
                categoryInput.value = item.getAttribute("data-category") || "";
                categoryForm.submit();
            });
        });

        if(categoryPrev){
            categoryPrev.addEventListener("click", function(event){
                event.stopPropagation();
                categoryPage--;
                renderCategoryPage();
            });
        }
        if(categoryNext){
            categoryNext.addEventListener("click", function(event){
                event.stopPropagation();
                categoryPage++;
                renderCategoryPage();
            });
        }
        if(categoryButton){
            categoryButton.addEventListener("show.bs.dropdown", function(){
                var selectedIndex = 0;
                categoryItems.forEach(function(item, index){
                    if(item.getAttribute("data-category") === categoryInput.value){
                        selectedIndex = index;
                    }
                });
                categoryPage = Math.floor(selectedIndex / categoryPageSize);
                renderCategoryPage();
            });
        }

        renderCategoryPage();
    }

    document.querySelectorAll(".comment-toggle").forEach(function(toggle){
        toggle.addEventListener("click", function(){
            var target = document.getElementById(toggle.getAttribute("aria-controls"));
            if(!target) return;

            var willOpen = toggle.getAttribute("aria-expanded") !== "true";
            toggle.setAttribute("aria-expanded", String(willOpen));
            target.hidden = !willOpen;
        });
    });
})();
</script>

<?php require_once("./partials/footer.php"); ?>
