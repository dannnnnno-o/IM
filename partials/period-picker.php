<?php
/* Shared period picker (Daily/Weekly/Monthly/Yearly + optional All Time).
   Expects in scope:
     $period        — return of resolve_period() from model.php
     $periodConfig  — [
         "action"       => form/link target, e.g. app_url("summary.php"),
         "allowAllTime" => bool,
         "allTimeActive"=> bool,
         "extraHidden"  => assoc of hidden inputs each form carries (e.g. type),
     ]

   Renders: toggle button-group + the four picker rows (hidden unless
   active). Auto-submit is included. */

$pickLinkState = $period["state"];
unset($pickLinkState["view"]);
$pickExtra = $periodConfig["extraHidden"] ?? [];
$pickAllowAllTime = !empty($periodConfig["allowAllTime"]);
$pickActiveView = !empty($periodConfig["allTimeActive"]) ? "all" : $period["view"];
$pickToday = !empty($periodConfig["today"]) ? $periodConfig["today"] : new DateTimeImmutable("today");

$pickViewLabels = [
    "daily"   => "Daily",
    "weekly"  => "Weekly",
    "monthly" => "Monthly",
    "yearly"  => "Yearly",
];
?>
<div class="btn-group view-toggle" role="group" aria-label="Period">
    <?php if($pickAllowAllTime): ?>
        <a class="btn <?= $pickActiveView === "all" ? "btn-primary is-active" : "btn-outline-secondary" ?>"
           href="<?= htmlspecialchars($periodConfig["action"] . "?" . http_build_query(array_filter(array_merge($pickExtra, ["view" => "all"])))) ?>"
           aria-current="<?= $pickActiveView === "all" ? "page" : "false" ?>">All Time</a>
    <?php endif; ?>
    <?php foreach($pickViewLabels as $pickKey => $pickLabel): ?>
        <a class="btn <?= $pickActiveView === $pickKey ? "btn-primary is-active" : "btn-outline-secondary" ?>"
           href="<?= htmlspecialchars($periodConfig["action"] . "?" . http_build_query(array_filter(array_merge(["view" => $pickKey], $pickLinkState, $pickExtra)))) ?>"
           aria-current="<?= $pickActiveView === $pickKey ? "page" : "false" ?>"><?= $pickLabel ?></a>
    <?php endforeach; ?>
</div>

<form method="get" action="<?= htmlspecialchars($periodConfig["action"]) ?>" id="dailyForm"
      class="d-flex flex-wrap align-items-center gap-2 <?= $pickActiveView === "daily" ? "" : "d-none" ?>">
    <input type="hidden" name="view" value="daily">
    <?php foreach($pickExtra as $pickName => $pickValue): ?>
        <input type="hidden" name="<?= htmlspecialchars($pickName) ?>" value="<?= htmlspecialchars($pickValue) ?>">
    <?php endforeach; ?>
    <label class="form-label mb-0 me-1" for="date">Date</label>
    <input type="date" class="form-control form-control-sm w-auto" id="date" name="date"
           max="<?= htmlspecialchars($pickToday->format("Y-m-d")) ?>"
           value="<?= htmlspecialchars($period["pickedDate"]->format("Y-m-d")) ?>">
</form>

<form method="get" action="<?= htmlspecialchars($periodConfig["action"]) ?>" id="weeklyForm"
      class="d-flex flex-wrap align-items-center gap-2 <?= $pickActiveView === "weekly" ? "" : "d-none" ?>">
    <input type="hidden" name="view" value="weekly">
    <?php foreach($pickExtra as $pickName => $pickValue): ?>
        <input type="hidden" name="<?= htmlspecialchars($pickName) ?>" value="<?= htmlspecialchars($pickValue) ?>">
    <?php endforeach; ?>
    <label class="form-label mb-0 me-1" for="week">Week</label>
    <select class="form-select form-select-sm w-auto" id="week" name="week">
        <option value="">This Week</option>
        <?php foreach($period["weekOptions"] as $pickOption): ?>
            <option value="<?= htmlspecialchars($pickOption["value"]) ?>"
                <?= ($pickLinkState["week"] ?? "") === $pickOption["value"] ? "selected" : "" ?>>
                <?= htmlspecialchars($pickOption["label"]) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<form method="get" action="<?= htmlspecialchars($periodConfig["action"]) ?>" id="monthlyForm"
      class="d-flex flex-wrap align-items-center gap-2 <?= $pickActiveView === "monthly" ? "" : "d-none" ?>">
    <input type="hidden" name="view" value="monthly">
    <?php foreach($pickExtra as $pickName => $pickValue): ?>
        <input type="hidden" name="<?= htmlspecialchars($pickName) ?>" value="<?= htmlspecialchars($pickValue) ?>">
    <?php endforeach; ?>
    <label class="form-label mb-0 me-1" for="month">Month</label>
    <select class="form-select form-select-sm w-auto" id="month" name="month">
        <option value="">This Month</option>
        <?php foreach($period["monthOptions"] as $pickOption): ?>
            <option value="<?= htmlspecialchars($pickOption["value"]) ?>"
                <?= ($pickLinkState["month"] ?? "") === $pickOption["value"] ? "selected" : "" ?>>
                <?= htmlspecialchars($pickOption["label"]) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<form method="get" action="<?= htmlspecialchars($periodConfig["action"]) ?>" id="yearlyForm"
      class="d-flex flex-wrap align-items-center gap-2 <?= $pickActiveView === "yearly" ? "" : "d-none" ?>">
    <input type="hidden" name="view" value="yearly">
    <?php foreach($pickExtra as $pickName => $pickValue): ?>
        <input type="hidden" name="<?= htmlspecialchars($pickName) ?>" value="<?= htmlspecialchars($pickValue) ?>">
    <?php endforeach; ?>
    <label class="form-label mb-0 me-1" for="year">Year</label>
    <select class="form-select form-select-sm w-auto" id="year" name="year">
        <option value="">This Year</option>
        <?php foreach($period["yearOptions"] as $pickOption): ?>
            <option value="<?= htmlspecialchars($pickOption["value"]) ?>"
                <?= ($pickLinkState["year"] ?? "") === $pickOption["value"] ? "selected" : "" ?>>
                <?= htmlspecialchars($pickOption["label"]) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<script>
(function(){
    ["dailyForm", "weeklyForm", "monthlyForm", "yearlyForm"].forEach(function(formId){
        var form = document.getElementById(formId);
        if(!form) return;

        Array.prototype.forEach.call(form.querySelectorAll("input, select"), function(control){
            control.addEventListener("change", function(){
                form.submit();
            });
        });
    });
})();
</script>
