{{-- Self-contained styles: Filament's compiled CSS does not include utility classes used by packages. --}}
<style>
    .eng {
        --surface: #ffffff; --surface-2: #f6f7f9; --line: #e6e8ec; --grid: #eef0f3;
        --ink: #0b0b0b; --ink-2: #52514e; --ink-3: #8a8883;
        --s1: #2a78d6; --s2: #eb6834; --good: #1a7f37; --bad: #c8312f;
        display: flex; flex-direction: column; gap: 1rem; color: var(--ink); font-size: .875rem;
    }
    .dark .eng {
        --surface: #18181b; --surface-2: #222227; --line: #2e2e33; --grid: #27272b;
        --ink: #f4f4f5; --ink-2: #c3c2b7; --ink-3: #8f8e88;
        --s1: #3987e5; --s2: #d95926; --good: #4ac26b; --bad: #f47067;
    }
    .eng-card { background: var(--surface); border: 1px solid var(--line); border-radius: .875rem; padding: 1.125rem 1.25rem; min-width: 0; }
    .eng .opacity-60 { opacity: .6; }
    .eng-card-title { font-weight: 600; font-size: .95rem; display: block; }
    .eng-muted { color: var(--ink-3); font-size: .78rem; }
    .eng-error { color: var(--bad); }
    .eng-card-head { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; flex-wrap: wrap; margin-bottom: .75rem; }

    .eng-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
    .eng-segment { display: inline-flex; background: var(--surface-2); border: 1px solid var(--line); border-radius: .625rem; padding: 3px; gap: 2px; flex-wrap: wrap; }
    .eng-segment button { padding: .3rem .75rem; border-radius: .45rem; color: var(--ink-2); font-size: .8rem; }
    .eng-segment button[aria-pressed="true"] { background: var(--surface); color: var(--ink); font-weight: 600; box-shadow: 0 1px 2px rgb(0 0 0 / .12); }

    .eng-stats { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); }
    .eng-stat-label { color: var(--ink-2); font-size: .78rem; }
    .eng-stat-value { white-space: nowrap; font-size: 1.5rem; font-weight: 650; line-height: 1.25; margin-top: .2rem; }
    .eng-delta { font-size: .75rem; color: var(--ink-3); }
    .eng-delta.up-good { color: var(--good); }
    .eng-delta.up-bad { color: var(--bad); }
    .eng-strip { display: flex; flex-wrap: wrap; gap: 1.5rem 2.75rem; }
    .eng-strip strong { display: block; font-size: 1.25rem; }

    .eng-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 430px), 1fr)); }

    .eng-legend { display: flex; gap: 1rem; font-size: .78rem; color: var(--ink-2); }
    .eng-key { display: inline-block; width: 14px; height: 3px; border-radius: 2px; margin-inline-end: .35rem; vertical-align: middle; }
    .eng-chart { display: grid; grid-template-columns: auto 1fr; column-gap: .6rem; direction: ltr; }
    .eng-yaxis { position: relative; height: 240px; min-width: 2.25rem; }
    .eng-yaxis span { position: absolute; right: 0; transform: translateY(-50%); font-size: .7rem; color: var(--ink-3); font-variant-numeric: tabular-nums; }
    .eng-plot { position: relative; height: 240px; }
    .eng-plot svg { width: 100%; height: 100%; overflow: visible; display: block; }
    .eng-cross { position: absolute; top: 0; bottom: 0; width: 1px; background: var(--ink-3); pointer-events: none; }
    .eng-tip { position: absolute; top: .25rem; background: var(--surface); border: 1px solid var(--line); border-radius: .5rem; padding: .45rem .65rem; box-shadow: 0 6px 20px rgb(0 0 0 / .16); pointer-events: none; white-space: nowrap; font-size: .75rem; z-index: 5; }
    .eng-tip b { font-size: .85rem; }
    .eng-xaxis { grid-column: 2; position: relative; height: 1.1rem; font-size: .7rem; color: var(--ink-3); margin-top: .4rem; }
    .eng-xaxis span { position: absolute; top: 0; white-space: nowrap; }

    .eng-scroll { overflow-x: auto; }
    .eng-table { width: 100%; border-collapse: collapse; font-size: .8rem; }
    .eng-table th { text-align: start; color: var(--ink-3); font-weight: 500; padding: .4rem .5rem; border-bottom: 1px solid var(--line); white-space: nowrap; }
    .eng-table td { padding: .45rem .5rem; border-bottom: 1px solid var(--grid); font-variant-numeric: tabular-nums; }
    .eng-table .num { text-align: end; white-space: nowrap; }
    .eng-name { font-weight: 500; word-break: break-word; }
    .eng-bar { height: 4px; background: var(--s1); border-radius: 0 4px 4px 0; margin-top: .3rem; min-width: 2px; }
    [dir="rtl"] .eng-bar { border-radius: 4px 0 0 4px; }
    .eng-tag { display: inline-block; font-size: .68rem; color: var(--ink-2); border: 1px solid var(--line); border-radius: 999px; padding: 0 .45rem; margin-inline-end: .35rem; }
    .eng-empty { color: var(--ink-3); padding: 1.5rem 0; text-align: center; }

    .eng-heat { display: grid; grid-template-columns: 2.5rem repeat(24, minmax(10px, 1fr)); gap: 2px; direction: ltr; min-width: 480px; }
    .eng-heat span { font-size: .68rem; color: var(--ink-3); align-self: center; }
    .eng-cell { aspect-ratio: 1; border-radius: 3px; background: var(--surface-2); }

    .eng-notice { border-color: var(--s2); }
    .eng-ask { display: flex; flex-direction: column; gap: .6rem; }
    .eng-ask textarea { width: 100%; background: var(--surface-2); border: 1px solid var(--line); border-radius: .625rem; padding: .7rem .85rem; color: var(--ink); font-size: .9rem; }
    .eng-ask-actions { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
    .eng-chips { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .9rem; }
    .eng-chip { border: 1px solid var(--line); border-radius: 999px; padding: .3rem .8rem; font-size: .78rem; color: var(--ink-2); }
    .eng-chip:hover { background: var(--surface-2); color: var(--ink); }
    .eng-thinking { align-items: center; gap: .75rem; color: var(--ink-2); }
    .eng-question { font-weight: 600; margin-bottom: .75rem; }
    .eng-answer { line-height: 1.65; margin-bottom: .75rem; }
    .eng-answer p, .eng-answer ul, .eng-answer ol, .eng-answer table { margin-bottom: .6rem; }
    .eng-answer ul { list-style: disc; padding-inline-start: 1.25rem; }
    .eng-answer ol { list-style: decimal; padding-inline-start: 1.25rem; }
    .eng-answer th, .eng-answer td { border: 1px solid var(--line); padding: .3rem .6rem; text-align: start; }
    .eng-details { margin-top: .75rem; color: var(--ink-2); font-size: .8rem; }
    .eng-details summary { cursor: pointer; }
    .eng-details pre { background: var(--surface-2); border-radius: .5rem; padding: .75rem; margin-top: .5rem; overflow-x: auto; white-space: pre-wrap; }

    [x-cloak] { display: none !important; }
    .eng-tooltip { position: fixed; z-index: 70; max-width: 19rem; background: var(--ink); color: var(--surface); padding: .5rem .7rem; border-radius: .5rem; font-size: .75rem; line-height: 1.45; font-weight: 400; pointer-events: none; box-shadow: 0 6px 20px rgb(0 0 0 / .25); text-align: start; white-space: normal; }
    .eng-info { display: inline-flex; align-items: center; justify-content: center; width: 1rem; height: 1rem; margin-inline-start: .35rem; border: 1px solid var(--ink-3); border-radius: 999px; color: var(--ink-3); font-size: .65rem; font-weight: 600; font-style: normal; line-height: 1; cursor: help; vertical-align: middle; }
    .eng-info:hover, .eng-info:focus { color: var(--ink); border-color: var(--ink); outline: none; }
    [data-tip]:not(.eng-info) { cursor: help; }
    .eng-segment button[data-tip], .eng-table th[data-tip] { cursor: pointer; }
</style>
