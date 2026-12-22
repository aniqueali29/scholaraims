<section id="builder-share" hidden>
    <div class="builder-card share-grid">
        <div class="share-poster">
            <h3><?= $escapeSetting($instData['institution_name'] ?? 'Online admissions') ?></h3>
            <?php if ($admissionQrUri): ?>
                <img src="<?= $escapeSetting($admissionQrUri) ?>" alt="QR code for the admission portal">
                <strong>Scan to apply online</strong>
            <?php else: ?>
                <p>QR code unavailable. Use the application link.</p>
            <?php endif; ?>
            <span class="share-print-url"><?= $escapeSetting($portalUrl) ?></span>
        </div>
        <div class="share-actions">
            <h3>Share the application form</h3>
            <p class="text-muted">Send applicants this link or print the QR code for your notice board.</p>
            <label for="admission-url">Application link</label>
            <div class="share-link">
                <input class="builder-input" id="admission-url" readonly value="<?= $escapeSetting($portalUrl) ?>">
                <button type="button" data-share="copy" class="builder-btn builder-btn-primary"><i class="ti ti-copy"></i>Copy</button>
            </div>
            <a href="<?= $escapeSetting($portalUrl) ?>" target="_blank" rel="noopener noreferrer">Open public portal <i class="ti ti-external-link"></i></a>
            <?php if ($admissionQrUri): ?>
            <div class="share-downloads">
                <button type="button" data-share="png" class="builder-btn"><i class="ti ti-download"></i>Download PNG</button>
                <a class="builder-btn" href="<?= $escapeSetting($admissionQrUri) ?>" download="admissions.svg"><i class="ti ti-download"></i>Download SVG</a>
                <button type="button" data-share="print" class="builder-btn"><i class="ti ti-printer"></i>Print poster</button>
            </div>
            <?php endif; ?>
            <p role="status" class="small mt-3 mb-0"></p>
        </div>
    </div>
</section>
