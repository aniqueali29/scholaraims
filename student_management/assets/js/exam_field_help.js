// Help is scoped to examination views. Match controls by stable identifiers, never by their values.
(() => {
    'use strict';
    const policy = {
        'ap-preset':'Start with the scoring rules closest to your exam. Check the component weights and grades before saving.',
        code:'Start with an uppercase letter. Use up to 40 uppercase letters, digits, underscores or hyphens, for example DAE_ANNUAL. Revisions keep the same code.',
        pass:'Minimum overall percentage needed to pass. The first passing grade must start here. Component minimums still apply.',
        grace:'Maximum points available to cover a shortfall on this paper. Set zero to disable grace. It cannot override a component minimum.',
        pool_points:'Optional total grace budget for one candidate across the cycle. Set a positive per-paper limit before sharing grace.',
        pool_subjects:'Limit how many subjects can receive shared grace for one candidate. Enter 1 to 50 when using a shared budget.',
        key:'Start with a lowercase letter and use up to 40 lowercase letters, digits or underscores. Give each component a unique key, such as lab_work.',
        max:'Enter the raw marks available for this assessment. For a paper marked out of 75, enter 75.',
        weight:'Enter a positive percentage with up to two decimal places. All component weights together must equal 100%.',
        minimum:'Minimum percentage required in this component alone. Leave blank if there is no separate minimum.',
        learning:'Choose manual entry or a learning category that supplies approved scores. Check the scheme and aggregation method.',
        label:'Use a unique label of up to 10 characters, such as A+ or B. Start with an uppercase letter or digit. The failing band must be F.',
        from:'Lowest percentage for this grade, inclusive. Start F at 0, the next grade at the pass mark, then increase each threshold.',
        grade_points:'Grade points for this band in the credit-weighted GPA. F must have zero points.',
        'ap-gpa':'Calculate GPA from official results and subject credits. An F contributes zero points with full credits. Missing, absent or held results pause calculation.',
        minimum_gpa:'Optional GPA needed for a promotion recommendation. Leave blank to calculate GPA without setting a promotion threshold.',
        selection_method:'Report sittings separately or choose how to select one official result across the listed final and resit cycles.',
        attempt_cycles:'List the final cycle code first, then resit or supplementary codes in order, separated by commas. Leave blank for separate results.',
        allowed_failures:'Maximum failed required subjects allowed for a promotion recommendation. Enter 0 to require a pass in every required subject.',
        attendance:'Minimum subject attendance for entry. Present and late count toward attendance. Approved leave and excused lectures are excluded. Leave blank to disable.',
        'ap-waive-attendance':'Allow a reviewed exception for this attendance rule. Enable only where the institution permits exceptions.',
        item:'Select the exact fee plan item students must clear. Check both the plan and item name.',
        mode:'Choose the required fee condition. No overdue balance can still allow amounts that are not due yet.',
        optional_fee:'Allow a reviewer to grant an exception for this fee item. Checking this does not grant an exception.',
        reasonLabel:'Explain why entry is blocked when this group matches. Use a reason staff can act on.',
        logic:'Choose how to combine checks in this group. All requires every check to match. Any requires at least one.',
        fact:'Select the eligibility evidence to check. Configure the corresponding attendance or fee requirement first.',
        feeRef:'Choose which fee requirement from this policy the check should evaluate.',
        flag:'Choose whether the selected condition must be true or false for this check to match.',
        comparison:'Choose how the recorded value must compare with the threshold. Use an inclusive operator if equality should count.',
        threshold:'Enter the threshold in the unit shown. Use a percentage for attendance rate or a count for lectures.',
        negate:'Reverse this check. Missing evidence stays unknown even when reversed.',
        sample:'Enter a sample raw score from zero to this component’s maximum. This tests the draft without changing student marks.',
        'ap-target-session':'Choose the academic session for the converted draft. Verify the program and fee mappings before continuing.',
        'ap-target-program':'Choose the program for the legacy fee mapping. Check each fee item before converting.',
        'ap-legacy-grades':'Enter one grade and its lowest percentage per line, for example F = 0. The first passing grade must match the pass percentage.',
        'ap-version':'Choose the approved policy version to apply to the selected scope and dates.',
        'ap-program':'Limit the selection to one program or leave All programs for a broader scope. Select a program before narrowing the subject.',
        'ap-session':'Choose the academic session for this scope. All sessions includes more than the active year.',
        'ap-subject':'Choose the exact subject, class and section mapping. All subjects keeps the broader program scope.',
        'ap-start':'First date this assignment applies, or the day to check which policy applies. The start date is included.',
        'ap-end':'First day this assignment no longer applies. For coverage through June 30, enter July 1.',
        'ap-default':'Use this as the institution-wide fallback for this period. Check the scope and conflicts before saving.',
        date:'Choose the exam day on or after the evidence cutoff. Check room, invigilator and candidate availability.',
        start:'Time the paper begins on the exam date. Overlapping bookings can prevent scheduling.',
        end:'Time the paper finishes. Choose a time later than the start on the same day.',
        room:'Enter the room identifier used across the timetable. Use the same spelling for the same physical room.',
        capacity:'Number of seats available for this exam in this room. Enter a whole number from 1 to 100000.',
        'ap-extra':'Choose the eligible admission to add to this roster. Verify the student and admission before confirming.',
        'ap-extra-note':'Explain the request or decision to add this admission to the roster. Include a reference staff can verify.',
        'ap-reason':'Record the reason for the roster decision after checking the selected admissions and policy.',
        'ap-permit-reason':'Explain the permit action for the selected candidates. Include the relevant clearance or correction reference.',
        reference:'Enter the identifying reference of the document supporting this exception so the reviewer can verify it.',
        expires_on:'Last day the requested exception should be valid. Choose today or a later date.',
        opens:'Enter the start of the assigned teacher’s marking access in your device’s local time.',
        closes:'Enter a time after opening, in your device’s local time. Teacher access ends at this time.',
        selected:'Include this candidate in the next batch action. Check the selected count before submitting.',
        kind:'Choose Sat exam to enter scores. Use Absent for a missed paper, even when a numeric zero would give the same total.',
        hold:'Explain why this result must be held from release. Leave blank when no hold is required.',
        'ap-auto-draft':'Save private work as you edit this sheet. Drafts still need to be submitted for verification.',
        'ap-review-note':'Enter the reason applying to all selected candidates. Use separate batches for different reasons.',
        'ap-effective':'Choose the activation date using the time zone shown. Check the cycle and roster before requesting activation.',
        'ap-release-note':'Explain the action on this cycle so the independent reviewer can verify the decision.'
    };

    const card = {
        hex_header_bg:'Enter the header background as a six-digit hex color, such as #1E3A8A.',
        hex_header_text:'Enter the header lettering color as a six-digit hex color, such as #FFFFFF.',
        hex_primary_color:'Enter the accent color as a six-digit hex color, such as #2563EB.',
        card_title:'Main heading printed on the admit card. Keep it short enough for the header.',
        subtitle:'Secondary heading below the main title. Check the preview for line breaks.',
        provisional_text:'Text for the provisional tag. This changes the printed wording only.',
        watermark_text:'Background text printed when the watermark is enabled. Keep it short and check readability.',
        logo_style:'Choose the appearance of the institution logo. Enable the logo in the visibility settings to see it.',
        header_bg_color:'Choose the header background. Check the contrast with the header text in the preview.',
        header_text_color:'Choose a readable text color against the header background.',
        primary_color:'Choose the accent color for the card’s brand details and lines.',
        show_logo:'Show the institution logo on the card.',
        show_photo:'Include the student photo for identity checks.',
        show_qr:'Print the QR code on the card. Keep the code visible and check a printed sample before distribution.',
        show_watermark:'Display the configured watermark behind the card details.',
        label_name:'Caption next to the student name. This changes the caption only.',
        label_father:'Caption for the father or guardian field on the printed card.',
        label_course:'Caption for the course or program shown on the card.',
        label_phone:'Caption for the contact number shown on the card.',
        label_ref:'Caption for the reference number shown on the card.',
        label_date:'Caption for the date shown on the card.',
        label_status:'Caption for the status shown on the card. Editing it does not change eligibility.',
        signature_label:'Name the signing authority printed below the signature area.',
        instructions:'Enter instructions for candidates. Review the preview to make sure all instructions fit on the printed card.'
    };
    const board = {
        sbteReason:'Identify the error in the completed dispatch and explain the correction for an independent reviewer.',
        sbte_registration_form_number:'Enter the registration number printed on the form issued to this student.',
        sbte_form_issue_date:'Enter the date the registration form was given to the student.',
        amount:'Enter the payment amount on this challan only. Record additional payments in separate rounds.',
        bank_submission_date:'Use the bank submission date on this payment’s receipt.',
        challan_number:'Enter the reference printed on this bank challan so the payment can be traced.',
        sbteFormReturnedToggle:'Mark this when the completed form has been received from the student.',
        sbte_form_returned_date:'Record when the student returned the completed form, on or after issue.',
        sbteSentToggle:'Mark only after dispatch to SBTE. Completed dispatches require approval for corrections.',
        sbte_sbte_forward_date:'Enter the actual dispatch date, on or after the return date and no later than today.',
        bulkSbteForwardDate:'Use the actual dispatch date shared by the selected students. Exclude students dispatched on a different date.',
        doc_type:'Choose the file format for the exported student records.',
        'export_columns[]':'Include this column in the exported file. Select only the student details you need.'
    };

    function policyGuide(el) {
        if (el.closest('#ap-cycle')) return; // Register paper already has inline guides.
        if (el.hasAttribute('data-component')) return el.readOnly
            ? 'This score comes from approved learning records. Review the source if it looks incorrect.'
            : 'Enter raw marks from zero to the maximum shown, with up to four decimal places. Weighting is automatic.';
        if (el.closest('.ap-example')) return 'Use a sample raw mark within the maximum shown. Preview checks the policy without recording a student result.';
        if (el.hasAttribute('data-source-fee')) return 'Match this legacy charge to the correct fee plan item. Check the plan name and item number.';
        if (el.closest('.ap-duty')) return 'Select an active staff member for this room. Check for overlapping duties before saving.';
        if (el.closest('.ap-seat')) return el.matches('select')
            ? 'Select the room for this candidate. Check the seat number against the capacity of the new room.'
            : 'Use a positive whole number within the room capacity. Each seat can be assigned only once per room.';
        if (el.closest('.ap-required')) return 'Choose a required subject for promotion. Check the mapping and credit hours when using GPA.';
        if (el.closest('.ap-person')) return 'Include this admission in the roster. Resolve missing required learning scores before selection.';
        if (el.closest('#ap-permits') && el.type==='checkbox') return 'Include this candidate in the permit action. Check eligibility and the current permit status first.';
        if (el.matches('textarea:not([id])')) {
            if (el.closest('[data-rule]')) return 'Explain your exception request or decision and identify the supporting evidence.';
            if (el.closest('[data-pane]')) return 'Explain the pilot decision after reviewing the comparison, requested scope and dates.';
            return 'Explain why this policy version should be approved or returned, referring to its rules and preview results.';
        }
        // Impact scope filters reuse IDs from the assignment form.
        if (el.closest('#ap-impact')) {
            if (el.id==='ap-version') return 'Follow the saved assignments or try one approved version across the selection. Recorded scores stay unchanged.';
            return;
        }
        return policy[el.id] || policy[el.name];
    }

    function guide(el) {
        if (el.matches('input[type="search"],[role="searchbox"]') || el.closest('[role="search"],.filters-group')) return;
        if (el.closest('#academic-policies')) return policyGuide(el);
        if (el.closest('.admit-studio-card')) return card[el.name] || card[el.id];
        if (el.closest('#sbteQueue') && el.matches('textarea')) return 'Explain the correction decision or withdrawal. This note becomes part of the request history.';
        if (el.matches('.sbte-payment-field')) return board[el.name.split('[').pop().replace(']','')];
        if (el.closest('#sbteRegistrationForm,#studentExportForm') || el.id==='bulkSbteForwardDate') {
            return board[el.id] || board[el.name];
        }
    }

    // Keep a single description for repeated marks and payment fields.
    const host=document.getElementById('exam-guide-content');
    if (!host || host.dataset.ready) return;
    host.dataset.ready='1';
    const descriptions=new Map();
    const controls='input:not([type=hidden]),select,textarea';
    const seen=new WeakSet();
    function describe(el,tip) {
        const ids=new Set((el.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean));
        ids.add(tip.id);
        el.setAttribute('aria-describedby',[...ids].join(' '));
    }
    function enhance(el) {
        if (!el.isConnected || seen.has(el)) return;
        const text=guide(el);
        if (typeof text!=='string') return;
        seen.add(el);
        let tip=descriptions.get(text);
        if (!tip) {
            tip=document.createElement('div');
            tip.id='exam-guide-'+descriptions.size;
            tip.className='exam-guide-popup';
            tip.setAttribute('role','tooltip');
            tip.setAttribute('popover','auto');
            tip.textContent=text;
            host.append(tip);
            descriptions.set(text,tip);
        }
        describe(el,tip);
        const label=el.labels?.[0] || el.closest('.comparison-field')?.querySelector('label') ||
            el.parentElement.querySelector(':scope > label:not([for])') ||
            (el.type==='color' ? el.closest('.col-12')?.querySelector('label') : null);
        const name=el.getAttribute('aria-label') || label?.textContent.trim().replace(/\s+/g,' ') ||
            el.placeholder || el.name || el.id.replaceAll('_',' ');
        const icon=document.createElement('span');
        icon.className='exam-guide-icon';
        icon.tabIndex=0;
        icon.setAttribute('role','button');
        icon.setAttribute('aria-label','Help for '+name);
        describe(icon,tip);
        if (label) {
            if (!el.labels?.length && el.id && !label.htmlFor) label.htmlFor=el.id;
            if (label.contains(el) && el.type!=='checkbox' && el.type!=='radio') {
                const caption=document.createElement('span');
                while (label.firstChild && label.firstChild!==el && !label.firstChild.contains(el)) caption.append(label.firstChild);
                caption.append(icon);
                label.prepend(caption);
            } else label.append(icon);
            if (!el.hasAttribute('aria-label') && !el.hasAttribute('aria-labelledby')) el.setAttribute('aria-label',name);
        } else {
            const wrap=document.createElement('span');
            wrap.className='exam-guide-control';
            el.before(wrap);
            wrap.append(el,icon);
        }
    }
    function scan(node) {
        if (node.nodeType!==1 || node.matches('option,script,style') || node.closest('#exam-guide-content,.exam-guide-icon')) return;
        if (node.matches(controls)) enhance(node);
        else node.querySelectorAll(controls).forEach(enhance);
    }

    let active, popup, timer;
    function hide() {
        clearTimeout(timer);
        active?.classList.remove('exam-guide-open');
        if (popup?.matches(':popover-open')) popup.hidePopover();
        active=popup=null;
    }
    function show(icon) {
        clearTimeout(timer);
        if (active===icon && popup.matches(':popover-open')) return;
        hide();
        active=icon;
        popup=document.getElementById(icon.getAttribute('aria-describedby'));
        icon.classList.add('exam-guide-open');
        popup.showPopover();
    }
    function handle(event) {
        if (event.type==='keydown' && event.key==='Escape' && popup?.matches(':popover-open')) {
            // Dismiss the help first, leaving the underlying Bootstrap dialog open.
            event.preventDefault();
            event.stopPropagation();
            hide();
            return;
        }
        const icon=event.target.closest?.('.exam-guide-icon');
        if (event.type==='toggle' && event.target===popup && !popup.matches(':popover-open')) hide();
        if (event.type==='pointerover' && event.pointerType==='mouse') {
            if (icon) show(icon);
            else if (event.target===popup) clearTimeout(timer);
            else if (active && !active.matches(':focus-visible') && !timer) timer=setTimeout(hide,160);
        }
        if (!icon) return;
        if (event.type==='focusin' && icon.matches(':focus-visible')) show(icon);
        if (event.type==='focusout' && active===icon) hide();
        if (event.type==='click' || (event.type==='keydown' && ['Enter',' '].includes(event.key))) {
            event.preventDefault();
            event.stopPropagation();
            show(icon);
        }
    }
    const events=['toggle','pointerover','focusin','focusout','click','keydown'];
    events.forEach(type=>document.addEventListener(type,handle,true));
    const observer=new MutationObserver(entries=>{
        if (!host.isConnected) {
            hide();
            events.forEach(type=>document.removeEventListener(type,handle,true));
            observer.disconnect();
            return;
        }
        if (active && !active.isConnected) hide();
        for (const entry of entries) entry.addedNodes.forEach(scan);
    });
    scan(document.body);
    observer.observe(document.body,{childList:true,subtree:true});
})();
