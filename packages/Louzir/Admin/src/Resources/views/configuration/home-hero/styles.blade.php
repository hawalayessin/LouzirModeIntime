<style>
    .hh { --hh-line: #e2e5ea; --hh-soft: #f5f6f8; --hh-card: #fff; --hh-text: #1f2937; --hh-muted: #5b6472; --hh-brand: #2563eb; --hh-bad: #b42318; --hh-good: #067647; color: var(--hh-text); font-size: 14px; line-height: 1.5; }
    .dark .hh { --hh-line: #2b3443; --hh-soft: #10161f; --hh-card: #111827; --hh-text: #e5e7eb; --hh-muted: #a3adbb; --hh-brand: #60a5fa; --hh-bad: #f97066; --hh-good: #47cd89; }
    /* The page wrapper clips horizontally, which would keep the bar from sticking to the window. */
    @media (min-width: 1024px) { .overflow-x-hidden:has(> .hh) { overflow: visible; } }
    .hh *, .hh *::before { box-sizing: border-box; }
    .hh-bar { position: sticky; z-index: 50; top: 58px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding-block: 12px; background: #fff; border-bottom: 1px solid var(--hh-line); }
    .dark .hh-bar { background: #030712; }
    .hh select { max-width: 100%; }
    .hh-bar h1 { margin-inline-end: auto; font-size: 20px; font-weight: 700; }
    .hh-state { display: inline-flex; align-items: center; gap: 8px; color: var(--hh-muted); font-size: 13px; }
    .hh-state::before { content: ''; width: 9px; height: 9px; border-radius: 50%; background: var(--hh-good); }
    .hh-state.is-dirty { color: #b54708; font-weight: 600; }
    .dark .hh-state.is-dirty { color: #fdb022; }
    .hh-state.is-dirty::before { background: currentColor; }
    .hh-lead { margin-block: 14px 18px; max-width: 80ch; color: var(--hh-muted); }
    .hh-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 38px; padding: 7px 14px; border: 1px solid var(--hh-line); border-radius: 8px; background: var(--hh-card); color: var(--hh-text); font-size: 13px; font-weight: 600; cursor: pointer; }
    .hh-btn:hover:not(:disabled) { background: var(--hh-soft); }
    .hh-btn.is-main { border-color: #1d4ed8; background: #1d4ed8; color: #fff; }
    .hh-btn.is-main:hover:not(:disabled) { background: #1e40af; }
    .hh-btn.is-bad { color: var(--hh-bad); }
    .hh-btn.is-icon { min-width: 38px; padding: 7px 8px; font-size: 16px; line-height: 1; }
    .hh-btn:disabled { opacity: .45; cursor: not-allowed; }
    .hh :is(button, a, input, textarea, select, [tabindex]):focus-visible { outline: 2px solid var(--hh-brand); outline-offset: 2px; }
    .hh-alert { margin-bottom: 18px; padding: 14px 16px; border: 1px solid #fda29b; border-radius: 10px; background: #fef3f2; color: #912018; }
    .hh-alert ul { margin-top: 6px; padding-inline-start: 18px; list-style: disc; }
    .hh-alert button { text-align: start; text-decoration: underline; }
    .hh-card { margin-bottom: 16px; padding: 18px; border: 1px solid var(--hh-line); border-radius: 12px; background: var(--hh-card); }
    .hh-card > h2, .hh h3 { font-size: 15px; font-weight: 700; }
    .hh h3 { margin-bottom: 10px; }
    .hh-note { color: var(--hh-muted); font-size: 12.5px; }
    .hh-error { display: block; margin-top: 4px; color: var(--hh-bad); font-size: 12.5px; }
    .hh-warn { display: block; margin-top: 4px; color: #b54708; font-size: 12.5px; }
    .dark .hh-warn { color: #fdb022; }
    .hh-version > .hh-badge { width: fit-content; }
    .hh-version > .hh-note { display: block; }
    .hh-versions { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-top: 12px; }
    .hh-version { position: relative; display: block; padding: 12px; border: 2px solid var(--hh-line); border-radius: 14px; cursor: pointer; }
    .hh-version.is-on { border-color: var(--hh-brand); background: color-mix(in srgb, var(--hh-brand) 5%, transparent); }
    .hh-version input { position: absolute; opacity: 0; }
    .hh-version:focus-within { outline: 2px solid var(--hh-brand); outline-offset: 2px; }
    .hh-version b { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 10px; font-size: 15px; }
    .hh-mock { position: relative; height: 180px; overflow: hidden; border-radius: 10px; background: #ddd; }
    .hh-mock-photo { position: absolute; inset: 14px 26px; overflow: hidden; border-radius: 9px; }
    .hh-mock-photo img { width: 100%; height: 100%; object-fit: cover; }
    .hh-mock-photo::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, rgba(0,0,0,.6), rgba(0,0,0,.05)); }
    .hh-mock-photo span { position: absolute; z-index: 1; inset-inline-start: 18px; top: 34%; max-width: 60%; color: #fff; font: 600 17px/1.25 Georgia, serif; }
    .hh-mock-serif { position: absolute; inset-inline: 0; top: 6px; overflow: hidden; text-align: center; font: 500 46px/1.15 Georgia, serif; white-space: nowrap; }
    .hh-mock-figure { position: absolute; left: 50%; bottom: 4px; height: 84%; transform: translateX(-50%); }
    .hh-mock-dot { position: absolute; width: 38px; height: 46px; border-radius: 9px; background: rgba(255,255,255,.93); box-shadow: 0 4px 10px rgba(0,0,0,.14); overflow: hidden; }
    .hh-mock-dot img { width: 100%; height: 100%; object-fit: cover; }
    .hh-badge { display: inline-flex; align-items: center; padding: 2px 9px; border-radius: 99px; background: var(--hh-soft); color: var(--hh-muted); font-size: 12px; font-weight: 600; white-space: nowrap; }
    .hh-badge.is-good { background: #dcfae6; color: #05603a; }
    .hh-badge.is-wait { background: #fef0c7; color: #93370d; }
    .hh-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 14px; }
    .hh-tabs, .hh-langs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 10px; background: var(--hh-soft); }
    :is(.hh-tabs, .hh-langs) button { min-height: 36px; padding: 6px 14px; border-radius: 7px; color: var(--hh-muted); font-size: 13px; font-weight: 600; }
    :is(.hh-tabs, .hh-langs) button[aria-selected="true"], .hh-langs button[aria-pressed="true"] { background: var(--hh-card); color: var(--hh-text); box-shadow: 0 1px 3px rgba(16,24,40,.14); }
    .hh-langs i { display: inline-block; width: 7px; height: 7px; margin-inline-start: 6px; border-radius: 50%; background: #dc6803; }
    .hh-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
    .hh-field { display: block; min-width: 0; }
    .hh-field > span:first-child { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 4px; font-size: 13px; font-weight: 600; }
    .hh-field em { font-style: normal; font-weight: 500; color: var(--hh-muted); }
    .hh :is(input[type="text"], input[type="search"], input[type="number"], textarea, select) { width: 100%; min-height: 40px; padding: 8px 11px; border: 1px solid var(--hh-line); border-radius: 8px; background: var(--hh-card); color: var(--hh-text); font-size: 14px; }
    .hh textarea { min-height: 76px; }
    .hh ::placeholder { color: #98a2b3; opacity: 1; }
    .hh [aria-invalid="true"] { border-color: var(--hh-bad) !important; }
    .hh input[type="range"] { width: 100%; accent-color: var(--hh-brand); }
    .hh input[type="color"] { width: 46px; height: 40px; padding: 2px; border: 1px solid var(--hh-line); border-radius: 8px; background: var(--hh-card); }
    .hh-switch { display: inline-flex; align-items: center; gap: 9px; font-size: 13px; font-weight: 600; cursor: pointer; }
    .hh-switch input { position: absolute; opacity: 0; }
    .hh-switch span { position: relative; width: 38px; height: 22px; border-radius: 99px; background: #98a2b3; transition: background .15s; flex: none; }
    .hh-switch span::before { content: ''; position: absolute; top: 3px; inset-inline-start: 3px; width: 16px; height: 16px; border-radius: 50%; background: #fff; transition: inset-inline-start .15s; }
    .hh-switch input:checked + span { background: #16803c; }
    .hh-switch input:checked + span::before { inset-inline-start: 19px; }
    .hh-switch input:focus-visible + span { outline: 2px solid var(--hh-brand); outline-offset: 2px; }
    .hh-item { margin-bottom: 12px; border: 1px solid var(--hh-line); border-radius: 12px; background: var(--hh-card); }
    .hh-item.has-error { border-color: var(--hh-bad); }
    .hh-item-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 10px 12px; }
    .hh-item-title { display: grid; flex: 1 1 160px; min-width: 0; }
    .hh-item-title strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .hh-drag { padding: 8px 4px; color: var(--hh-muted); cursor: grab; font-size: 18px; line-height: 1; }
    .hh-thumb { display: block; width: 92px; height: 54px; flex: none; overflow: hidden; border-radius: 8px; background: var(--hh-soft); }
    .hh-thumb.is-portrait { width: 48px; height: 62px; }
    .hh-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .hh-thumb.is-portrait img { object-fit: contain; }
    .hh-item.is-off .hh-thumb { opacity: .45; }
    .hh-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .hh-body { display: grid; grid-template-columns: minmax(0, 420px) minmax(0, 1fr); gap: 24px; padding: 18px; border-top: 1px solid var(--hh-line); }
    .hh-stack > * + * { margin-top: 16px; }
    .hh-screens { display: grid; grid-template-columns: minmax(0, 1fr) 104px; gap: 12px; align-items: start; }
    .hh-screen { position: relative; overflow: hidden; border-radius: 10px; background: #252525; color: #fff; }
    .hh-screen.is-desktop { aspect-ratio: 16 / 9; }
    .hh-screen.is-mobile { aspect-ratio: 9 / 16; background: #f7f4f0; color: #161616; }
    .hh-screen img { width: 100%; height: 100%; object-fit: cover; }
    .hh-screen.is-mobile img { height: auto; aspect-ratio: 8 / 5; }
    .hh-screen-copy { position: absolute; inset: 0; display: flex; flex-direction: column; justify-content: center; gap: 4px; padding: 0 9%; }
    .hh-screen.is-mobile .hh-screen-copy { position: static; padding: 8px; }
    .hh-screen-copy small { font-size: 8px; text-transform: uppercase; }
    .hh-screen-copy b { font: 600 18px/1.15 Georgia, serif; }
    .hh-screen-copy i { font: italic 12px/1.3 Georgia, serif; color: #e8d5ce; }
    .hh-screen-copy span { max-width: 70%; font-size: 8.5px; line-height: 1.45; }
    .hh-screen-copy u { align-self: flex-start; margin-top: 4px; padding: 3px 9px; border-radius: 99px; background: #fff; color: #181818; font-size: 8px; font-weight: 700; text-decoration: none; }
    .hh-screen.is-mobile :is(b) { font-size: 12px; }
    .hh-screen.is-mobile i { font-size: 9px; color: #69564a; }
    .hh-screen.is-mobile span { max-width: none; font-size: 6.5px; }
    .hh-screen.is-mobile u { background: #181818; color: #fff; }
    .hh-image-state { display: block; margin-block: 8px 6px; font-size: 12.5px; color: var(--hh-muted); }
    .hh-photo { position: relative; display: grid; place-items: center; min-height: 420px; padding: 14px; border-radius: 12px; overflow: hidden; }
    .hh-photo-box { position: relative; line-height: 0; cursor: crosshair; touch-action: none; }
    .hh-photo-box.is-plain { cursor: default; touch-action: auto; }
    .hh-photo-box img { max-height: 460px; max-width: 100%; width: auto; user-select: none; -webkit-user-drag: none; }
    .hh-photo-empty { display: grid; place-items: center; gap: 10px; padding: 30px; text-align: center; color: #3f3a36; }
    .hh-photo-empty svg { height: 250px; opacity: .25; }
    .hh-mark { position: absolute; width: 30px; height: 30px; margin: -15px; border: 2px solid #fff; border-radius: 50%; background: rgba(20,14,10,.7); color: #fff; font-size: 13px; font-weight: 700; line-height: 26px; text-align: center; cursor: grab; touch-action: none; }
    .hh-mark.is-on { background: #1d4ed8; box-shadow: 0 0 0 4px rgba(29,78,216,.28); }
    .hh-piece { display: grid; grid-template-columns: 26px 48px minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid var(--hh-line); border-radius: 10px; }
    .hh-piece + .hh-piece { margin-top: 8px; }
    .hh-piece.is-on { border-color: var(--hh-brand); }
    .hh-piece-number { display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: var(--hh-soft); font-size: 12px; font-weight: 700; }
    .hh-piece.is-on .hh-piece-number { background: #1d4ed8; color: #fff; }
    .hh-piece-img { width: 48px; height: 48px; border-radius: 8px; object-fit: cover; background: var(--hh-soft); }
    .hh-piece-text { min-width: 0; text-align: start; }
    .hh-piece-text strong { display: block; overflow-wrap: anywhere; font-size: 13.5px; }
    .hh-results { margin-top: 8px; max-height: 300px; overflow-y: auto; border: 1px solid var(--hh-line); border-radius: 10px; }
    .hh-results button { display: grid; grid-template-columns: 42px minmax(0, 1fr); gap: 10px; align-items: center; width: 100%; padding: 8px 10px; text-align: start; }
    .hh-results button + button { border-top: 1px solid var(--hh-line); }
    .hh-results button:hover:not(:disabled) { background: var(--hh-soft); }
    .hh-results button:disabled { opacity: .5; cursor: not-allowed; }
    .hh-results img { width: 42px; height: 42px; border-radius: 7px; object-fit: cover; }
    .hh-empty { padding: 40px 20px; border: 1.5px dashed var(--hh-line); border-radius: 12px; text-align: center; }
    .hh-empty p { max-width: 56ch; margin: 6px auto 16px; color: var(--hh-muted); }
    @media (max-width: 1100px) { .hh-body { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 1023px) { .hh-bar { position: static; } }
    @media (max-width: 560px) { .hh-screens { grid-template-columns: minmax(0, 1fr); } .hh-screen.is-mobile { width: 104px; } .hh-piece { grid-template-columns: 26px 40px minmax(0, 1fr); } .hh-piece > .hh-actions { grid-column: 3; } .hh-card, .hh-body { padding: 12px; } }
</style>
