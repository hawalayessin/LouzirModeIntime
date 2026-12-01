<style>
    .louzir-wardrobe { position: relative; isolation: isolate; overflow: clip; height: clamp(530px, calc(100svh - 166px), 880px); color: var(--wardrobe-ink); background-color: var(--wardrobe-color); background-image: radial-gradient(ellipse 50% 62% at 50% 48%, rgba(255,255,255,.5), rgba(255,255,255,0) 74%); transition: background-color .9s cubic-bezier(.22, 1, .36, 1), color .5s ease; }
    /* First line upright, second one in italics: the head overlaps the lower line only. */
    .louzir-storefront .louzir-wardrobe .louzir-wardrobe-title { position: absolute; z-index: 0; inset-inline: 0; top: 4%; margin: 0 auto; padding-inline: 16px; max-width: 12.5em; font-family: "Playfair Display", "Bodoni MT", Didot, Georgia, "Noto Naskh Arabic", "Times New Roman", serif; font-size: clamp(52px, min(6.9vw, 13svh), 124px); font-weight: 500; font-style: italic; line-height: 1.06; letter-spacing: -.035em; text-align: center; text-wrap: balance; color: inherit; pointer-events: none; user-select: none; }
    .louzir-storefront .louzir-wardrobe .louzir-wardrobe-title::first-line { font-style: normal; }
    [dir="rtl"] .louzir-wardrobe .louzir-wardrobe-title { max-width: 8.4em; letter-spacing: 0; font-style: normal; line-height: 1.22; }
    .louzir-wardrobe-stage { position: absolute; z-index: 1; inset: 0; touch-action: pan-y; cursor: grab; }
    .louzir-wardrobe-stage.is-dragging { cursor: grabbing; }
    .louzir-wardrobe-floor { position: absolute; z-index: 1; bottom: 1.6%; left: 50%; width: min(320px, 56vw); height: 36px; transform: translateX(-50%); border-radius: 50%; background: radial-gradient(closest-side, rgba(20,14,10,.34), rgba(20,14,10,0)); }
    .louzir-wear { position: absolute; z-index: 20; left: 50%; bottom: 3.5%; height: 80%; transform: translateX(-50%); opacity: 0; visibility: hidden; transition: opacity .6s ease, visibility 0s linear .6s; pointer-events: none; }
    .louzir-wear.is-active { opacity: 1; visibility: visible; transition-delay: 0s; }
    .louzir-wear img { display: block; width: auto; max-width: none; height: 100%; user-select: none; }
    .louzir-wear-form { display: none; width: auto; height: 100%; fill: currentColor; opacity: .16; }
    .louzir-wear.is-missing img { display: none; }
    .louzir-wear.is-missing .louzir-wear-form { display: block; }
    .louzir-wear-spot { position: absolute; width: 16px; height: 16px; margin: -8px; border: 3px solid #fff; border-radius: 50%; background: #1a1614; box-shadow: 0 2px 10px rgba(20,14,10,.3); opacity: 0; transform: scale(.4); transition: transform .25s ease, opacity .25s ease; }
    .louzir-wear-spot.is-lit { opacity: 1; transform: none; }

    .louzir-wardrobe-orbit { position: absolute; inset: 0; margin: 0; padding: 0; list-style: none; pointer-events: none; }
    .louzir-wardrobe-ring { position: absolute; z-index: 2; left: 50%; top: 62%; border: 1px solid currentColor; border-radius: 50%; opacity: .26; pointer-events: none; }
    .louzir-wardrobe-orbit[hidden], .louzir-wardrobe-ring[hidden], .louzir-look[hidden], .louzir-look-actions[hidden], .louzir-look-total[hidden], .louzir-wardrobe-toggle[hidden], .louzir-look select[hidden] { display: none; }
    .louzir-wardrobe-orbit li { display: contents; }
    .louzir-outfit-card { position: absolute; left: 50%; top: 62%; width: 112px; margin: -80px 0 0 -56px; padding: 8px 8px 9px; border: 1px solid transparent; border-radius: 6px; background: rgba(255,255,255,.9); color: #1a1614; box-shadow: 0 10px 26px rgba(20,14,10,.09); pointer-events: auto; cursor: pointer; will-change: transform; transition: border-color .3s ease, background .3s ease; -webkit-user-select: none; user-select: none; }
    .louzir-outfit-card[aria-pressed="true"], .louzir-outfit-card.is-chosen { border-color: #1a1614; background: #fff; }
    .louzir-outfit-figure { display: block; height: 116px; }
    .louzir-outfit-figure img { display: block; width: 100%; height: 100%; object-fit: contain; }
    .louzir-piece-image img { display: block; width: 100%; height: 100%; object-fit: cover; }
    .louzir-outfit-name { display: block; margin-top: 7px; overflow: hidden; font-size: 11px; font-weight: 600; line-height: 1.35; text-align: center; text-overflow: ellipsis; white-space: nowrap; }
    /* Each flying piece is cut out of the outfit photo itself, so it lands exactly where it is worn. */
    .louzir-flight { position: absolute; z-index: 60; left: 0; top: 0; background-repeat: no-repeat; -webkit-mask: radial-gradient(closest-side, #000 62%, transparent); mask: radial-gradient(closest-side, #000 62%, transparent); pointer-events: none; will-change: transform, opacity; }

    .louzir-wardrobe-looks { position: absolute; z-index: 2; inset: 0; width: min(100%, 1520px); margin-inline: auto; padding: 0 40px 34px; pointer-events: none; }
    .louzir-look { display: grid; grid-template: "space-a space-b buy" minmax(0, 1fr) "copy space-b space-c" auto "checkout space-b space-c" auto / minmax(0, 390px) minmax(0, 1fr) minmax(0, 272px); height: 100%; }
    .louzir-look-copy, .louzir-look-buy, .louzir-look-checkout { pointer-events: auto; }
    .louzir-look-copy { grid-area: copy; max-width: 270px; }
    .louzir-look-checkout { grid-area: checkout; }
    /* A text shown in another language keeps its own direction, aligned with the column. */
    .louzir-look-copy [dir="auto"] { text-align: left; }
    [dir="rtl"] .louzir-look-copy [dir="auto"] { text-align: right; }
    .louzir-look-buy { grid-area: buy; align-self: start; margin-top: 34px; padding: 16px 18px; border: 1px solid rgba(26,22,20,.14); border-radius: 6px; background: rgba(255,255,255,.72); color: #1a1614; }
    .louzir-look.is-entering :is(.louzir-look-copy, .louzir-look-buy, .louzir-look-checkout) { animation: louzir-look-in .55s cubic-bezier(.22, 1, .36, 1) both; }
    .louzir-look.is-entering .louzir-look-buy { animation-delay: .12s; }
    @keyframes louzir-look-in { from { opacity: 0; transform: translateY(14px); } }
    .louzir-look-count { display: block; margin-block: 2px 8px; font-size: 12px; }
    .louzir-storefront .louzir-wardrobe .louzir-look h2 { margin: 0; font-family: "Playfair Display", "Bodoni MT", Didot, Georgia, "Noto Naskh Arabic", serif; font-size: clamp(28px, 2.7vw, 42px); font-weight: 500; line-height: 1.15; overflow-wrap: anywhere; color: inherit; }
    .louzir-look-phrase { margin-top: 8px; font-size: 14px; line-height: 1.55; }
    .louzir-look-buy h3 { margin-bottom: 10px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
    .louzir-look-pieces { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
    .louzir-look-pieces li { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: 12px; align-items: center; padding-top: 8px; border-top: 1px solid rgba(26,22,20,.12); }
    .louzir-piece-image { display: block; height: 50px; overflow: hidden; border-radius: 4px; background: #f1ece6; }
    .louzir-look-pieces li div { display: grid; gap: 2px; font-size: 13px; line-height: 1.4; }
    .louzir-look-pieces li div a { font-weight: 600; overflow-wrap: anywhere; }
    .louzir-look-pieces li div a:hover { text-decoration: underline; }
    .louzir-piece-price { font-variant-numeric: tabular-nums; }
    .louzir-piece-note { color: #6a5d54; font-size: 12px; }
    :is(.louzir-piece-price, .louzir-piece-note, .louzir-look-status):empty { display: none; }
    .louzir-look-pieces li.is-unavailable { opacity: .62; }
    .louzir-look select { width: 100%; min-height: 40px; margin-top: 4px; padding: 6px 10px; border: 1px solid #cfc5bb; border-radius: 10px; background: #fff; color: #1a1614; font-size: 13px; }
    .louzir-look select[aria-invalid="true"] { border-color: #b42318; }
    .louzir-look-total { display: flex; align-items: baseline; gap: 10px; margin-top: 10px; font-size: 13px; }
    .louzir-look-total strong { order: -1; font-size: 20px; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .louzir-look-status { margin-top: 8px; font-size: 13px; line-height: 1.45; }
    .louzir-look-status.is-error { padding: 6px 10px; border-radius: 4px; background: #fff; color: #b42318; }
    .louzir-look-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .louzir-wardrobe-button { display: inline-flex; flex: 0 1 auto; align-items: center; justify-content: center; gap: 8px; min-height: 46px; padding: 10px 18px; border: 1px solid currentColor; border-radius: 4px; background: transparent; color: inherit; font-size: 13px; font-weight: 700; line-height: 1.35; text-align: center; transition: transform .15s ease, opacity .2s ease; }
    .louzir-wardrobe-button.is-primary { border-color: var(--store-button, #1a1614); background: var(--store-button, #1a1614); color: var(--store-button-text, #fff); }
    .louzir-wardrobe-button:active { transform: scale(.98); }
    .louzir-wardrobe-button:disabled { opacity: .5; cursor: not-allowed; }
    .louzir-wardrobe-button svg { width: 18px; height: 18px; flex: none; }
    .louzir-wardrobe-toggle { position: absolute; z-index: 3; bottom: 24px; inset-inline-end: 28px; display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid currentColor; border-radius: 50%; background: rgba(255,255,255,.14); color: inherit; font-size: 13px; }
    .louzir-home .louzir-wardrobe :is(a, button, select):focus-visible { outline: 2px solid #1a1614; outline-offset: 2px; }
    .louzir-home .louzir-wardrobe:focus-visible, .louzir-home .louzir-wardrobe .louzir-wardrobe-toggle:focus-visible { outline: 2px solid currentColor; outline-offset: -5px; }

    @media (max-width: 1399px) { .louzir-look-copy { max-width: 230px; } }
    @media (max-height: 780px) and (min-width: 1100px) {
        .louzir-outfit-card { width: 92px; margin: -66px 0 0 -46px; padding: 6px 6px 7px; }
        .louzir-outfit-figure { height: 92px; }
        .louzir-look-buy { margin-top: 22px; padding: 12px 16px; }
        .louzir-wardrobe-looks { padding-bottom: 22px; }
    }
    @media (max-width: 1279px) {
        .louzir-wardrobe-looks { padding-inline: 24px; }
        .louzir-look { grid-template-columns: minmax(0, 390px) minmax(0, 1fr) minmax(0, 250px); }
        .louzir-look-buy { padding: 14px; }
    }
    /* Below this width the text no longer fits beside the figure: the stage comes first, then the outfit. */
    @media (max-width: 1099px) {
        .louzir-wardrobe { height: auto; padding-bottom: 28px; }
        .louzir-storefront .louzir-wardrobe .louzir-wardrobe-title { top: 16px; max-width: 9em; font-size: clamp(38px, 11vw, 104px); }
        .louzir-wardrobe-stage { position: relative; height: clamp(460px, 118vw, 720px); }
        .louzir-wear { height: 80%; bottom: 4%; }
        .louzir-wardrobe-looks { position: relative; inset: auto; padding: 0 20px; }
        .louzir-look { grid-template: "copy" auto "buy" auto "checkout" auto / minmax(0, 1fr); gap: 16px; height: auto; max-width: 620px; margin-inline: auto; }
        .louzir-look-buy { margin-top: 0; }
        .louzir-wardrobe-button { flex: 1 1 auto; }
        .louzir-look-total { justify-content: space-between; margin-top: 0; }
        .louzir-look-total strong { order: 0; }
        .louzir-look-copy, .louzir-wardrobe .louzir-look-copy [dir="auto"] { padding: 0; text-align: center; }
        .louzir-look-copy { max-width: none; }
        .louzir-wardrobe-stage + .louzir-wardrobe-looks { z-index: 2; }
        .louzir-wardrobe-toggle { top: calc(clamp(460px, 118vw, 720px) - 58px); bottom: auto; inset-inline-end: 14px; }
        .louzir-outfit-card { width: 80px; margin: -56px 0 0 -40px; padding: 5px 5px 6px; }
        .louzir-outfit-figure { height: 80px; }
        .louzir-outfit-name { margin-top: 4px; font-size: 10px; }
    }
    @media (prefers-reduced-motion: reduce) { .louzir-wardrobe { transition: none; } .louzir-wear { transition: none; } }
    .louzir-home[data-motion-enabled="0"] :is(.louzir-wardrobe, .louzir-wear, .louzir-look-copy, .louzir-look-buy, .louzir-look-checkout) { animation: none !important; transition: none !important; }
</style>
