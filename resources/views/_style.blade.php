{{-- All plugin styles. Scoped under .eoln; colours are variables with one dark-mode block
     (LibreNMS puts .dark on <html>). Dark values follow LibreNMS tw_dark.css. --}}
@once
<style>
.eoln { font-size:13px; --eoln-text:#333; --eoln-sub:#6c757d; --eoln-line:#e3e6ea; --eoln-soft:#f6f7f9; --eoln-bg:#fff; --eoln-border:#ddd; --eoln-ctl:#ccd1d6;
    --eoln-accent:#337ab7; --eoln-accent-bg:#eaf2fa; --eoln-hover:#eef4fb; --eoln-danger:#a4161a; --eoln-st:#9aa2aa; }
.dark .eoln { --eoln-text:#e1e3e5; --eoln-sub:#a3abb3; --eoln-line:#1c1e22; --eoln-soft:#353a41; --eoln-bg:#2e3338; --eoln-border:rgba(0,0,0,.6); --eoln-ctl:#4f565d;
    --eoln-accent:#5d9fd8; --eoln-accent-bg:#2f4152; --eoln-hover:#49515a; --eoln-danger:#f08a80; }
.eoln-muted, .eolp-sub, .eolp-pos { color:var(--eoln-sub); }
.eoln-note { color:var(--eoln-sub); font-size:12px; line-height:1.4; margin-top:2px; }
.eoln-sep { color:var(--eoln-sub); margin:0 5px; }
.eoln-note code, .eoln-override-form code { padding:0 3px; font-size:90%; color:inherit; background:rgba(127,127,127,.15); border-radius:3px; }
.eoln-note .fa-external-link, .eoln-val .fa-external-link { font-size:10px; margin-left:2px; }
.eoln-toolbar { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.eoln-toolbar .btn-group .btn.active { font-weight:700; }
.eoln .eoln-tabs a { font-size:14px; }

/* lifecycle status: a dot and plain text; table rows get a native-style status bar */
.eolp-st-past_support, .eolp-st-override_bad { --eoln-st:#c0392b; }
.eolp-st-support_ending { --eoln-st:#e08a1e; }
.eolp-st-past_sale { --eoln-st:#c9a400; }
.eolp-st-current { --eoln-st:#2e8b57; }
.eolp-st-possible, .eolp-st-unconfirmed { --eoln-st:#337ab7; }
.dark .eolp-st-past_support, .dark .eolp-st-override_bad { --eoln-st:#e5675b; }
.dark .eolp-st-support_ending { --eoln-st:#f0a04b; }
.dark .eolp-st-past_sale { --eoln-st:#e3c341; }
.dark .eolp-st-current { --eoln-st:#5cb85c; }
.dark .eolp-st-possible, .dark .eolp-st-unconfirmed { --eoln-st:#5d9fd8; }
.eolp-status { display:inline-flex; align-items:center; gap:6px; white-space:nowrap; color:var(--eoln-text); }
.eolp-status::before { content:""; width:8px; height:8px; border-radius:50%; background:var(--eoln-st); flex:none; }
/* hollow dot = no confirmed notice (never reads as "current") */
.eolp-st-unconfirmed.eolp-status::before, .eolp-st-no_dates.eolp-status::before, .eolp-st-unmatched.eolp-status::before, .eolp-st-override_bad.eolp-status::before, .eolp-st-not_synced.eolp-status::before { background:transparent; box-shadow:inset 0 0 0 1.5px var(--eoln-st); }
.eoln tr.eolp-rowbar > td:first-child { box-shadow:inset 3px 0 0 var(--eoln-st); padding-left:11px !important; }

/* KEV: understated dark-red link to {product}#known-exploited on eol.network */
a.eoln-kev, a.eoln-kev:visited { color:var(--eoln-danger, #a4161a) !important; font-weight:600; white-space:nowrap; text-decoration:none; }
a.eoln-kev:hover, a.eoln-kev:focus { text-decoration:underline; }
.eoln-kev .fa { font-size:10px; margin-left:1px; opacity:.8; }
.eolp-status + .eoln-kev { margin-left:10px; }

/* plan state: plain text, the icon carries the decision; unplanned is muted */
.eolp-plan { white-space:nowrap; font-weight:600; color:var(--eoln-text); }
.eolp-plan .fa { color:var(--eoln-accent); margin-right:3px; }
.eolp-noplan { white-space:nowrap; color:var(--eoln-sub); font-style:italic; }
.eolp-noplan .fa { margin-right:3px; font-style:normal; }
.eolp-scope { font-size:11px; color:var(--eoln-sub); margin-left:4px; }

/* override control: summary looks like a btn-xs, the form is a compact inset */
.eoln-override > summary { display:inline-flex; align-items:center; gap:4px; list-style:none; cursor:pointer; user-select:none; padding:1px 7px; font-size:12px; line-height:18px;
    border-radius:3px; border:1px solid var(--eoln-ctl); background:var(--eoln-bg); color:var(--eoln-text); white-space:nowrap; }
.eoln-override > summary::-webkit-details-marker { display:none; }
.eoln-override > summary .fa { font-size:11px; opacity:.8; }
.eoln-override > summary:hover, .eoln-override[open] > summary { background:var(--eoln-soft); }
.eoln-override-form { margin-top:6px; padding:8px 10px; border:1px solid var(--eoln-ctl); border-radius:4px; background:var(--eoln-soft); }
.eoln-override-form .eoln-muted { font-size:12px; }

/* device card on the LibreNMS device page: same type scale as the native System panel */
.eoln-card { font-size:inherit; }
.eoln-card .eoln-row { position:relative; }
.eoln-card .eoln-val { padding-right:4px; }
.eoln-card .eoln-matchrow { align-items:start; }
.eoln-card .eoln-matchrow > .eoln-val { padding-right:112px; }
.eoln-card .eoln-matchrow .eoln-override > summary { position:absolute; top:4px; right:8px; }
.eoln-card .eoln-matchrow .eoln-override-form { margin-right:-104px; margin-bottom:4px; }

/* page headers */
.eoln .eoln-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px 16px; margin:10px 0; }
.eoln .eoln-head h3 { margin:0; font-size:20px; }
.eoln .eoln-head h3 small { font-size:13px; }
.eoln .eoln-tb-label { font-size:12px; color:var(--eoln-sub); }
.eoln .eoln-tb-sep { width:1px; height:22px; background:var(--eoln-ctl); margin:0 2px; }
.eolp-head { display:flex; align-items:flex-end; justify-content:space-between; gap:12px; flex-wrap:wrap; margin:10px 0 12px; }
.eolp-head h3 { margin:0; font-size:20px; line-height:1.2; }
.eolp-head .eolp-meta { margin-top:3px; color:var(--eoln-sub); }
.eolp-head .eolp-meta b { color:var(--eoln-text); font-weight:600; }

/* overview: summary strip */
.eoln .eoln-sum { display:flex; flex-wrap:wrap; margin:0 0 14px; border:1px solid var(--eoln-border); border-radius:4px; background:var(--eoln-bg); overflow:hidden; }
.eoln .eoln-sum-cell { flex:1 1 130px; padding:6px 12px 7px; border-right:1px solid var(--eoln-line); color:inherit !important; text-decoration:none !important; min-width:0; }
.eoln .eoln-sum-cell:last-child { border-right:0; }
.eoln a.eoln-sum-cell:hover { background:var(--eoln-soft); }
.eoln .eoln-sum-cell.is-active { background:var(--eoln-accent-bg); }
.eoln .eoln-sum-cell.is-first { flex-grow:1.4; }
.eoln .eoln-sum-n { font-size:18px; font-weight:600; line-height:1.2; font-variant-numeric:tabular-nums; }
.eoln .eoln-sum-n.is-zero, .eoln .eoln-dash { color:var(--eoln-sub); font-weight:400; }
.eoln .eoln-sum-l { font-size:12px; line-height:1.35; margin-top:2px; color:var(--eoln-sub); }
.eoln .eoln-sum-l .eolp-status { color:inherit; }
.eoln .eoln-sum-cell.is-active .eolp-status { color:var(--eoln-text); font-weight:600; }

/* panels */
.eoln .eoln-panel > .panel-heading { padding:7px 12px; display:flex; align-items:baseline; gap:4px 10px; flex-wrap:wrap; }
.eoln .eoln-panel > .panel-heading .panel-title { font-size:14px; font-weight:600; }
.eoln .eoln-ph-note { font-size:12px; color:var(--eoln-sub); }
.eoln .eoln-ph-right { margin-left:auto; font-size:12px; }
.eoln .eoln-secondary > .panel-heading { background:transparent; }

/* dense tables (plans list, overview): one 12px line per row, 32px high, detail inline or in tooltips */
.eolp-list { margin:0 !important; font-size:12px; }
.eolp-list > thead > tr > th { position:sticky; top:0; z-index:2; background:var(--eoln-soft); padding:6px 8px !important; font-size:11px; font-weight:600; text-transform:uppercase;
    letter-spacing:.03em; color:var(--eoln-sub); white-space:nowrap; border-bottom:1px solid var(--eoln-line) !important; }
.dark .eolp-list > thead > tr > th { background:#3e444c; }
.eolp-list > tbody > tr > td { padding:0 8px !important; height:32px; vertical-align:middle !important; white-space:nowrap; border-top-color:var(--eoln-line) !important; }
.eoln .eolp-list > tbody + tbody { border-top:1px solid var(--eoln-line); }
.eolp-list > tbody > tr.eolp-row { cursor:pointer; }
.eolp-list > tbody > tr.eolp-row:hover > td, .eolp-list > tbody > tr.eolp-row:focus-within > td { background:var(--eoln-hover); }
.eolp-list .eolp-dev a { font-weight:600; }
.eolp-list .eolp-dev a:focus { outline:none; text-decoration:underline; }
.eolp-list .eolp-trunc { display:inline-block; max-width:180px; overflow:hidden; text-overflow:ellipsis; vertical-align:middle; }
.eolp-list .eolp-num, .eoln-num, .eoln-date { font-variant-numeric:tabular-nums; white-space:nowrap; }
.eoln-num { text-align:right; }
.eolp-list .eolp-rel { color:var(--eoln-sub); margin-left:4px; }
.eolp-list .eolp-go { width:22px; color:var(--eoln-sub); text-align:right; }
.eolp-list tr.eolp-row:hover .eolp-go { color:var(--eoln-accent); }
.eolp-list .eolp-empty td { height:auto; padding:28px 8px !important; text-align:center; white-space:normal; }
.eolp-list .eolp-sep { border-left:1px solid var(--eoln-line); }
.eolp-list .eoln-sub, .eolp-list .eoln-vendor, .eolp-list .eoln-mono, .eolp-list .eoln-planlink { font-size:12px; }
.eolp-list .eolp-status { font-size:12px; color:var(--eoln-sub); gap:5px; }
.eolp-list .eolp-status::before { width:7px; height:7px; }
.eolp-list .eoln-grp .eolp-status { color:var(--eoln-text); }
.eolp-list a.eoln-kev { font-weight:400; }
.eoln .eoln-sub { color:var(--eoln-sub); }
.eoln .eoln-vendor { color:var(--eoln-sub); margin-left:3px; }
.eoln .eoln-mono { font-family:Menlo, Monaco, Consolas, "Courier New", monospace; }
.eoln .eoln-vcell { font-weight:600; color:var(--eoln-text); }
.eoln .eoln-mcell a { color:inherit; }
.eoln .eoln-mcell a:hover { color:var(--eoln-accent); }
/* the plan cell takes the space that is left and truncates, so the table never grows past its panel */
.eoln .eoln-plancell { width:100%; max-width:0; overflow:hidden; text-overflow:ellipsis; }
.eoln .eoln-plancell .eolp-sub { margin-left:3px; }
.eoln .eoln-planlink { margin-left:8px; }
.eoln .eoln-grp > td { background:var(--eoln-soft); padding:6px 8px !important; height:30px !important; white-space:normal !important; }
.eoln .eoln-grp .eoln-grp-n { font-weight:600; margin:0 6px; }
.eoln .eoln-grp .eoln-grp-why { color:var(--eoln-sub); }
.eoln .eoln-grp-toggle { margin-left:8px; white-space:nowrap; }
.eoln .eoln-collapsed .eoln-grp-row { display:none; }
@media (max-width: 1299px) {
    .eolp-list .eolp-c-eos, .eolp-list .eolp-rel, .eolp-list .eolp-vendor, .eoln .eoln-planbits { display:none; }
    .eolp-list .eolp-trunc { max-width:120px; }
    .eolp-list > tbody > tr > td, .eolp-list > thead > tr > th { padding-left:6px !important; padding-right:6px !important; }
}
@media (max-width: 1099px) { .eolp-list .eolp-c-loc { display:none; } }

/* overview: device-list popover and the override form as a dropdown, both on <details> */
.eoln .eoln-fix { width:1%; white-space:nowrap; text-align:right; }
.eoln .eoln-fix-row + .eoln-fix-row { margin-top:2px; }
.eoln .eoln-fix-hw { font-size:11px; color:var(--eoln-sub); margin-right:4px; }
.eoln .eoln-pop, .eoln .eoln-fix .eoln-override { position:relative; display:inline-block; text-align:left; }
.eoln .eoln-pop > summary { list-style:none; cursor:pointer; white-space:nowrap; color:var(--eoln-accent); }
.eoln .eoln-pop > summary::-webkit-details-marker { display:none; }
.eoln .eoln-pop > summary .fa { font-size:10px; opacity:.7; margin-left:3px; }
.eoln .eoln-pop-body, .eoln .eoln-fix .eoln-override > .eoln-override-form { position:absolute; z-index:40; top:calc(100% + 3px); right:0; text-align:left; white-space:normal;
    box-shadow:0 6px 16px rgba(0,0,0,.25); }
.eoln .eoln-pop-body { min-width:240px; max-height:280px; overflow:auto; padding:6px 0; font-size:12px; background:var(--eoln-bg); border:1px solid var(--eoln-ctl); border-radius:4px; }
.eoln .eoln-fix .eoln-override > .eoln-override-form { width:400px; margin-top:0; }
.eoln .eoln-pop-body a { display:block; padding:2px 12px; white-space:nowrap; }
.eoln .eoln-pop-body a:hover { background:var(--eoln-soft); text-decoration:none; }
.eoln .eoln-pop-h { padding:2px 12px 4px; font-size:11px; color:var(--eoln-sub); border-bottom:1px solid var(--eoln-line); margin-bottom:4px; }
/* the override button is a quiet pencil until the row is hovered or it is in use */
.eoln .eoln-fix .eoln-override > summary { font-size:0; padding:0 6px; }
.eoln .eoln-fix .eoln-override > summary .fa { font-size:12px; }
.eoln .eoln-fix .eoln-override:not([open]) > summary { opacity:.5; }
.eoln tr:hover .eoln-fix .eoln-override > summary, .eoln .eoln-fix .eoln-override > summary:focus { opacity:1; }
.eoln .eoln-foot2 { display:flex; justify-content:space-between; gap:6px 16px; flex-wrap:wrap; font-size:12px; color:var(--eoln-sub); padding:2px 2px 20px; }
.eoln .eoln-foot2 form { display:inline; }

/* plans list: filter bar in the panel heading */
.eolp-filters { display:flex; gap:6px; flex-wrap:wrap; align-items:center; }
.eolp-filters .form-control { width:auto; height:28px; padding:3px 8px; font-size:12px; }
.eolp-filters .eolp-search { position:relative; flex:1 1 240px; max-width:340px; }
.eolp-filters .eolp-search .form-control { width:100%; padding-left:26px; }
.eolp-filters .eolp-search .fa { position:absolute; left:9px; top:8px; font-size:12px; color:#7a8288; pointer-events:none; }

/* plan page: header card */
.eolp-crumbs { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin:10px 0 8px; font-size:12px; }
.eolp-card { display:flex; gap:16px; align-items:center; justify-content:space-between; flex-wrap:wrap; padding:12px 16px; margin-bottom:14px; border:1px solid var(--eoln-border);
    border-left:4px solid var(--eoln-st); border-radius:4px; background:var(--eoln-bg); }
.eolp-card h3 { margin:0; font-size:20px; line-height:1.25; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
.eolp-card h3 .eolp-status, .eolp-card h3 .eoln-kev { font-size:13px; font-weight:600; }
.eolp-card .eolp-facts { margin-top:4px; display:flex; gap:4px 16px; flex-wrap:wrap; color:var(--eoln-sub); font-size:12px; }
.eolp-card .eolp-facts b { color:var(--eoln-text); font-weight:600; }
.eolp-card .eolp-key { text-align:right; }
.eolp-card .eolp-big { font-size:18px; font-weight:700; line-height:1.2; color:var(--eoln-text); }
.eolp-card .eolp-key .eolp-sub { font-size:11px; }

/* plan page: facts, siblings */
.eolp-facts-table, .eolp-siblings { margin:0 !important; }
.eolp-facts-table th { width:40%; font-weight:normal; color:var(--eoln-sub); }
.eolp-facts-table th, .eolp-facts-table td, .eolp-siblings td { padding:6px 12px !important; vertical-align:middle !important; }
.eolp-facts-table tr:first-child > *, .eolp-siblings tr:first-child td { border-top:0 !important; }
.eolp-facts-table tr.eolp-key-row td { font-weight:700; }
.eolp-cves { margin-top:6px; max-height:106px; overflow:auto; font-family:Menlo, Consolas, monospace; font-size:11px; line-height:1.6; }
.eolp-cves a { white-space:nowrap; }
.eolp-note { font-size:11px; color:var(--eoln-sub); margin-top:4px; line-height:1.4; }
.eolp-siblings { font-size:12px; }

/* plan page: editor */
.eolp-editor .panel-heading { display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; }
.eolp-editor .panel-body { padding:18px 20px 6px; }
.eolp-editor .eolp-field { margin-bottom:18px; }
.eolp-editor .eolp-label { display:block; font-weight:600; margin-bottom:6px; }
.eolp-editor .eolp-label small { font-weight:normal; color:var(--eoln-sub); font-size:12px; }
.eolp-editor .form-control { height:36px; font-size:14px; }
.eolp-editor textarea.form-control { height:auto; min-height:180px; resize:vertical; line-height:1.5; }
.eolp-inherit { display:flex; gap:10px; align-items:flex-start; padding:9px 12px; margin-bottom:18px; border-radius:4px; background:var(--eoln-accent-bg); font-size:12px; line-height:1.45; }
.eolp-inherit .fa { color:var(--eoln-accent); margin-top:2px; }
.eolp-grid { display:grid; grid-template-columns:minmax(0, 2fr) minmax(0, 1.1fr) minmax(0, 1.1fr); gap:0 14px; }
@media (max-width: 991px) { .eolp-grid { grid-template-columns:1fr 1fr; } .eolp-grid > :first-child { grid-column:1 / -1; } }
/* scope tiles and the decision buttons are plain radios (no JS); the decision looks like a pressed btn-default */
.eolp-opts { display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:8px; }
.eolp-opt, .eolp-seg label { position:relative; margin:0; font-weight:normal; cursor:pointer; }
.eolp-opt input, .eolp-seg input { position:absolute; opacity:0; width:1px; height:1px; }
.eolp-opt input:focus-visible + span, .eolp-seg input:focus-visible + span { outline:2px solid var(--eoln-accent); outline-offset:2px; }
.eolp-opt > span { display:flex; gap:10px; align-items:flex-start; height:100%; padding:9px 12px; border:1px solid var(--eoln-ctl); border-radius:4px; }
.eolp-opt > span::before { content:""; flex:none; width:14px; height:14px; margin-top:2px; border-radius:50%; border:1.5px solid #9aa2aa; box-sizing:border-box; }
.eolp-opt > span b { display:block; font-weight:600; color:var(--eoln-text); }
.eolp-opt > span em { display:block; font-style:normal; font-size:12px; color:var(--eoln-sub); }
.eolp-opt:hover > span, .eolp-opt input:checked + span { border-color:var(--eoln-accent); }
.eolp-opt input:checked + span { background:var(--eoln-accent-bg); }
.eolp-opt input:checked + span::before { border:4px solid var(--eoln-accent); }
.eolp-seg { display:grid; grid-template-columns:repeat(4, 1fr); border:1px solid var(--eoln-ctl); border-radius:4px; overflow:hidden; }
.eolp-seg label + label > span { border-left:1px solid var(--eoln-ctl); }
.eolp-seg span { display:flex; align-items:center; justify-content:center; gap:7px; height:36px; padding:0 8px; color:var(--eoln-text); white-space:nowrap; }
.eolp-seg span .fa { color:var(--eoln-sub); }
.eolp-seg label:hover span { background:var(--eoln-soft); }
.eolp-seg input:checked + span { background:#e6e6e6; box-shadow:inset 0 3px 5px rgba(0,0,0,.125); font-weight:600; }
.dark .eolp-seg input:checked + span { background:#4f565d; }
.eolp-seg input:checked + span .fa { color:var(--eoln-accent); }
.eolp-bar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.eolp-bar .btn { min-width:84px; }
.eolp-bar .btn-primary { min-width:130px; font-weight:600; }
.eolp-bar .eolp-hint { font-size:11px; color:var(--eoln-sub); }
.eolp-bar .eolp-remove { margin-left:auto; color:var(--eoln-danger); }

/* overrides page: the override button keeps its label */
.eoln-ovr .eoln-fix .eoln-override > summary, .eoln-ovr .eoln-fix .eoln-override:not([open]) > summary { font-size:12px; padding:1px 8px; opacity:1; }
.eoln-ovr .eoln-fix .eoln-override > summary .fa { font-size:11px; }
.eoln-ovr .eoln-add select { flex:2 1 320px; max-width:520px; }
.eoln-ovr .eoln-add input[name=part] { flex:1 1 240px; }
.eoln-ovr .eoln-add input[name=vendor] { flex:0 1 200px; }
@media (max-width: 1299px) { .eoln-ovr .eolp-list .eolp-trunc { max-width:170px !important; } }
.eoln-ovr .eoln-intro { max-width:860px; margin:-4px 0 12px; color:var(--eoln-sub); line-height:1.5; }

/* summary: one stacked share bar (2px surface gaps, 4px rounded ends), quarter bars in one hue */
.eoln .eoln-hero { font-size:16px; margin:0 0 12px; }
.eoln .eoln-hero b { font-size:22px; }
.eoln .eoln-sbar { display:flex; gap:2px; height:22px; border-radius:4px; overflow:hidden; background:var(--eoln-soft); margin-bottom:10px; }
.eoln .eoln-sbar.is-mini { height:10px; margin:0; min-width:120px; }
.eoln .eoln-seg { display:block; background:var(--eoln-st); min-width:3px; }
.eoln .eoln-legend { margin:0 !important; max-width:520px; }
.eoln .eoln-legend td, .eoln .eoln-qtable td, .eoln .eoln-breakdown td, .eoln .eoln-breakdown th { vertical-align:middle !important; border-top-color:var(--eoln-line) !important; }
.eoln .eoln-qtable, .eoln .eoln-breakdown { margin:0 !important; }
.eoln .eoln-qlabel { width:80px; white-space:nowrap; font-variant-numeric:tabular-nums; }
.eoln .eoln-qbar { display:block; height:12px; border-radius:0 4px 4px 0; background:var(--eoln-accent); }
.eoln .eoln-bname { max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.eoln .eoln-bbar { width:45%; }
@media print {
    .navbar, .eoln-tabs, .eoln-noprint, #footer { display:none !important; }
    .eoln .eoln-seg, .eoln .eoln-qbar { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
}

/* settings */
.eoln.eoln-settings .form-group { margin-bottom:10px; }
.eoln.eoln-settings .control-label { font-weight:600; }
.eoln.eoln-settings .help-block { font-size:12px; margin:4px 0 0; color:var(--eoln-sub); }
.eoln.eoln-settings .eoln-narrow { max-width:220px; }
.eoln.eoln-settings .panel-body { padding:12px 15px 4px; }
.eoln.eoln-settings .checkbox-inline { margin-right:12px; }
.eoln.eoln-settings .checkbox-inline + .checkbox-inline { margin-left:0; }
.eoln .eoln-runs td { white-space:nowrap; }
.eoln .eoln-runs td.eoln-msg { white-space:normal; font-size:12px; color:var(--eoln-sub); }
</style>
@endonce
