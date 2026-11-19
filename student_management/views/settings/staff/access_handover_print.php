<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ScholarAIMS Access &amp; Service Handover — <?= $e($staff['name']) ?></title>
    <link rel="stylesheet" href="<?= $e($appBase) ?>student_management/assets/css/staff_access_handover.css?v=<?= getAssetVersion() ?>">
    <script src="<?= $e($appBase) ?>student_management/assets/js/staff_access_handover.js?v=<?= getAssetVersion() ?>" defer></script>
</head>
<body>
    <div class="handover-toolbar">
        <span>Review the pre-filled duties before printing. Edits on this page are for this print only.</span>
        <button type="button" id="printHandover">Print / Save PDF</button>
    </div>

    <main class="handover-sheet">
        <header class="handover-header">
            <?php if ($logoUrl !== ''): ?><img src="<?= $e($logoUrl) ?>" alt="<?= $e($institutionName) ?> logo"><?php endif; ?>
            <div class="handover-heading">
                <h1><?= $e($institutionName) ?></h1>
                <h2>ScholarAIMS Access &amp; Service Handover</h2>
            </div>
        </header>

        <section class="handover-identity" aria-label="Staff account details">
            <div><strong>Staff Member</strong><span class="colon">:</span><span class="line"><?= $e($staff['name']) ?></span></div>
            <div><strong>Position / Section</strong><span class="colon">:</span><span class="line"><?= $e($staff['position']) ?> / <?= $e($staff['department']) ?></span></div>
            <div><strong>Assigned Username / Account ID</strong><span class="colon">:</span><span class="line"><?= $e($staff['username']) ?> / #<?= (int)$staff['id'] ?></span></div>
            <div><strong>Handover Date / Review Date</strong><span class="colon">:</span><span class="line date-lines"><i></i><b>/</b><i></i></span></div>
        </section>

        <section class="handover-section" aria-labelledby="workTitle">
            <h3 id="workTitle">Assigned Work and Payment Boundary</h3>
            <div class="work-rows">
                <div><strong>Main Responsibility</strong><span>:</span><p contenteditable="true" role="textbox" aria-label="Main responsibility" spellcheck="true"><?= $e($staff['main_responsibility']) ?></p></div>
                <div><strong>Bills and Workflow</strong><span>:</span><p contenteditable="true" role="textbox" aria-label="Bills and workflow" spellcheck="true"><?= $e($staff['billing_workflow']) ?></p></div>
                <div><strong>Scope Limit</strong><span>:</span><p contenteditable="true" role="textbox" aria-label="Scope limit" spellcheck="true"><?= $e($staff['scope_limit']) ?></p></div>
            </div>
        </section>

        <section class="handover-section" aria-labelledby="rulesTitle">
            <h3 id="rulesTitle">Operating Rules</h3>
            <ol class="rules">
                <li>Use only your named login. Keep passwords and verification codes private; log out of shared devices.</li>
                <li>Use the account only for assigned duties. Ask your manager before requesting a change in access.</li>
                <li>Keep student and finance information confidential; use only approved institute channels.</li>
                <li>Preserve original voucher, invoice, receipt and audit records. Never reuse a number to conceal a transaction.</li>
                <li>Report an incorrect bill, duplicate payment, missing record, suspected misuse or lost login promptly.</li>
                <li>A bill is not proof of payment. Only authorized Finance staff may verify and record money received.</li>
            </ol>
        </section>

        <section class="handover-section" aria-labelledby="guidanceTitle">
            <h3 id="guidanceTitle">Access and Guidance Received</h3>
            <div class="guidance-row"><strong>Functions shown and checked with the staff member</strong><span>:</span><p contenteditable="true" role="textbox" aria-label="Functions shown"></p></div>
            <div class="guidance-row"><strong>Pending request or issue at handover</strong><span>:</span><label><input type="checkbox"> None</label><strong class="details-label">Details:</strong><p contenteditable="true" role="textbox" aria-label="Pending request details"></p></div>
        </section>

        <section class="handover-section acknowledgement" aria-labelledby="ackTitle">
            <h3 id="ackTitle">Staff Acknowledgement</h3>
            <p>I confirm that my ScholarAIMS account and the functions listed above have been handed over and explained to me. I understand my responsibilities and limits, and I am satisfied with the access and guidance provided as of the date I sign. I have no further request at this time except any item written above. For a later issue or additional access request, I will contact the CSIT Department.</p>
        </section>

        <table class="signatures">
            <thead><tr><th>Signatory</th><th>Name</th><th>Signature</th><th>Date</th></tr></thead>
            <tbody>
                <tr><th>Staff Member</th><td><?= $e($staff['name']) ?></td><td></td><td></td></tr>
                <tr><th>Department Head / Approving Authority</th><td></td><td></td><td></td></tr>
                <tr><th>CSIT Representative</th><td></td><td></td><td></td></tr>
            </tbody>
        </table>

        <footer class="handover-footer"><span></span><strong>ScholarAIMS Access &amp; Service Handover&nbsp; | &nbsp;Controlled copy</strong></footer>
    </main>
</body>
</html>
