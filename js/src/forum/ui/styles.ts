/*
 * Rosette's page styles live in its lazy chunk, not in forum.css: every page loads forum.css, and only
 * contest pages need these. Colours come from Flarum's own custom properties (text, muted, control,
 * body, primary), so themes and dark mode apply; the rose accent is mixed with the page's background so it
 * reads on both. Link rules start with html:not(#x-hi) to beat themes that recolour every link.
 */
const css = `
.Rosette{--r-rose:#c8324b;--r-rose-soft:color-mix(in srgb,var(--r-rose) 12%,var(--body-bg));--r-line:var(--control-bg);--r-gold:#d4a21a;--r-silver:#9aa4b1;--r-bronze:#b5733e;--r-ok:#1f7a4d;color:var(--text-color)}
html[data-theme^=dark] .Rosette{--r-rose:#ef6b80;--r-ok:#5fcf95}
.Rosette *{min-width:0}
.Rosette-hero{border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:12px;overflow:hidden;background:var(--body-bg);margin-bottom:20px}
.Rosette-heroArt{position:relative;min-height:140px;display:flex;align-items:flex-end;padding:18px 22px;color:#fff;background:linear-gradient(120deg,#13233f,#2c4a77 55%,#c8324b)}
.Rosette-heroArt .Rosette-ribbon{position:absolute;right:18px;top:12px}
.Rosette-heroArt h1{margin:6px 0 0;font-size:clamp(24px,4vw,34px);line-height:1.1}
html:not(#x-hi) .Rosette .Rosette-heroArt h1,html:not(#x-hi) .Rosette .Rosette-heroArt h1 a{color:#fff;text-decoration:none}
html:not(#x-hi) .Rosette h2,html:not(#x-hi) .Rosette h3{color:var(--text-color)}
.Rosette-pill{display:inline-flex;align-items:center;gap:5px;padding:2px 9px;border-radius:99px;font-size:12px;font-weight:700;background:var(--control-bg);color:var(--control-color);white-space:nowrap}
.Rosette-heroArt .Rosette-pill{background:rgba(255,255,255,.2);color:#fff}
.Rosette-heroBody{padding:16px 22px;display:grid;gap:14px}
.Rosette-theme b{color:var(--r-rose)}
.Rosette-steps{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;margin:0;padding:0;list-style:none}
.Rosette-steps li{padding:8px 10px;border-top-width:4px;border-top-style:solid;border-top-color:var(--r-line);font-size:13px;color:var(--muted-color)}
.Rosette-steps li.is-done{border-color:var(--primary-color);color:var(--text-color)}
.Rosette-steps li.is-now{border-color:var(--r-rose);color:var(--text-color);font-weight:700}
.Rosette-steps small{display:block;font-weight:400;color:var(--muted-color)}
.Rosette-facts{display:flex;flex-wrap:wrap;gap:6px 18px;font-size:13px;color:var(--muted-color);margin:0;padding:0;list-style:none}
.Rosette-facts b{color:var(--text-color)}
.Rosette-weights{display:flex;min-height:30px;border-radius:6px;overflow:hidden;font-size:12px;font-weight:700;color:#fff}
.Rosette-weights span{display:flex;align-items:center;padding:0 10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.Rosette-note{font-size:13px;color:var(--muted-color)}
.Rosette-panel{margin:0 0 18px;padding:14px 18px;border-radius:10px;background:var(--r-rose-soft);display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
.Rosette-panel.is-plain{background:var(--control-bg)}
.Rosette-meter{height:8px;border-radius:9px;background:var(--body-bg);width:220px;max-width:100%;overflow:hidden;margin-top:8px}
.Rosette-meter i{display:block;height:100%;background:var(--r-rose)}
.Rosette-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.Rosette-tabs{display:flex;gap:4px;border-bottom-width:1px;border-bottom-style:solid;border-bottom-color:var(--r-line);margin:0 0 16px;overflow-x:auto;scrollbar-width:none}
.Rosette-tabs .Button{border-radius:0;border-bottom:2px solid transparent;flex-shrink:0;background:none}
.Rosette-tabs .Button.active{border-bottom-color:var(--r-rose);color:var(--text-color);font-weight:700}
.Rosette-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(210px,100%),1fr));gap:16px}
.Rosette-entry{display:flex;flex-direction:column;border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:10px;overflow:hidden;background:var(--body-bg)}
.Rosette-cover{display:block;width:100%;aspect-ratio:16/9;height:auto;object-fit:cover;background:var(--control-bg)}
.Rosette-entryBody{padding:10px 12px 12px;display:grid;gap:6px;flex:1}
.Rosette-entryBody h3{margin:0;font-size:15px;overflow-wrap:anywhere}
.Rosette-who{font-size:12.5px;color:var(--muted-color);display:flex;flex-wrap:wrap;gap:4px;align-items:center}
.Rosette-foot{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:auto;flex-wrap:wrap}
.Rosette-done{color:var(--r-ok);font-weight:700;font-size:13px}
.Rosette-flag{font-size:12px;font-weight:700;padding:1px 8px;border-radius:99px;background:var(--control-bg);color:var(--control-color)}
.Rosette-flag.is-bad{background:var(--r-rose-soft);color:var(--r-rose)}
.Rosette-empty{padding:28px 12px;text-align:center;color:var(--muted-color)}
.Rosette-crit{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 12px;align-items:center;margin-bottom:12px}
.Rosette-crit small{color:var(--muted-color);font-size:13px}
.Rosette-stars{grid-row:1/3;grid-column:2;display:flex;gap:0}
.Rosette-stars button{width:40px;height:44px;border:0;background:none;font-size:26px;line-height:1;color:color-mix(in srgb,var(--muted-color) 40%,transparent);padding:0;cursor:pointer}
.Rosette-stars.is-ten button{width:28px;font-size:18px}
.Rosette-stars button.on{color:var(--r-gold)}
.Rosette-stars button:focus-visible{outline-width:2px;outline-style:solid;outline-color:var(--primary-color);outline-offset:-2px}
.Rosette-opened{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 12px;border-radius:8px;background:var(--control-bg);font-size:14px;margin-bottom:14px}
html:not(#x-hi) .Rosette a.Rosette-link,html:not(#x-hi) .Modal a.Rosette-link{color:var(--primary-color);text-decoration:underline}
.Rosette-podium{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;align-items:end;margin:8px 0 22px}
.Rosette-place{border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:10px;background:var(--body-bg);text-align:center;padding:14px 12px;display:grid;gap:6px;justify-items:center}
.Rosette-place.is-1{order:2;padding-top:24px}.Rosette-place.is-2{order:1}.Rosette-place.is-3{order:3}
.Rosette-place .Rosette-cover{border-radius:6px}
.Rosette-score{font-size:24px;font-weight:800}
.Rosette-awards{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:22px}
.Rosette-award{display:flex;gap:10px;align-items:center;padding:8px 12px;border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:10px;background:var(--body-bg);font-size:13px}
.Rosette-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.Rosette-table{border-collapse:collapse;width:100%;font-size:14px}
.Rosette-table th,.Rosette-table td{padding:9px 10px;border-bottom-width:1px;border-bottom-style:solid;border-bottom-color:var(--r-line);text-align:left;white-space:nowrap;color:var(--text-color)}
.Rosette-table th{font-size:12px;color:var(--muted-color)}
.Rosette-table .n{text-align:right;font-variant-numeric:tabular-nums}
.Rosette-bars{display:flex;gap:3px;width:120px}.Rosette-bars i{display:block;height:8px;border-radius:4px}
.Rosette-prov{display:inline-flex;gap:6px;align-items:center;padding:4px 10px;border-radius:99px;background:color-mix(in srgb,#e0a400 18%,var(--body-bg));color:var(--text-color);font-size:12.5px;font-weight:700}
.Rosette-list{display:grid;gap:12px}
.Rosette-row{display:flex;gap:14px;align-items:center;padding:12px 14px;border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:10px;background:var(--body-bg);color:var(--text-color)}
html:not(#x-hi) .Rosette a.Rosette-row{color:var(--text-color);text-decoration:none}
.Rosette-row:hover{border-color:var(--primary-color)}
.Rosette-row h3{margin:0;font-size:16px}
.Rosette-row .Rosette-ribbon{flex:none}
.RosetteForm fieldset{border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:10px;padding:12px 14px;margin:0 0 14px;display:grid;gap:10px}
.RosetteForm legend{font-weight:700;padding:0 6px;color:var(--text-color)}
.RosetteForm .Rosette-two{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(200px,100%),1fr));gap:10px}
.RosetteForm label.checkbox{display:flex;gap:8px;align-items:flex-start;font-weight:400}
.RosetteForm .Rosette-seg{display:flex;flex-wrap:wrap;gap:6px}
.RosetteForm .Rosette-seg .Button.active{background:var(--primary-color);color:var(--body-bg)}
.Rosette-critRow{display:grid;grid-template-columns:minmax(0,1fr) 84px 44px;gap:8px;align-items:center}
.Rosette-total{font-weight:700}.Rosette-total.is-bad{color:var(--r-rose)}.Rosette-total.is-ok{color:var(--r-ok)}
.Rosette-userPick{display:flex;flex-wrap:wrap;gap:6px}
.Rosette-userPick .Rosette-pill button{border:0;background:none;color:inherit;cursor:pointer;padding:0 0 0 4px}
.Rosette-suggest{display:grid;border-width:1px;border-style:solid;border-color:var(--r-line);border-radius:6px;overflow:hidden}
.Rosette-suggest button{text-align:left;padding:8px 10px;border:0;background:var(--body-bg);color:var(--text-color);cursor:pointer}
.Rosette-suggest button:hover,.Rosette-suggest button:focus-visible{background:var(--control-bg)}
.Rosette-flags li{margin:6px 0}
.Rosette-kinds{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:10px}
.Rosette-kinds .Button{display:grid;gap:4px;justify-items:start;text-align:left;white-space:normal;height:auto;padding:12px 14px}
.Rosette-kinds .Button.active{outline-width:2px;outline-style:solid;outline-color:var(--primary-color)}
@media(max-width:767px){
.Rosette-steps{grid-template-columns:repeat(2,minmax(0,1fr))}
.Rosette-grid{grid-template-columns:repeat(auto-fill,minmax(min(150px,100%),1fr));gap:10px}
.Rosette-entryBody{padding:8px 10px 10px}
.Rosette-entryBody .Rosette-note{display:none}
.Rosette-foot .Rosette-actions .Button{padding:6px 10px}
.Rosette-heroArt .Rosette-ribbon{width:76px;height:76px}
.Rosette-podium{grid-template-columns:minmax(0,1fr)}
.Rosette-place,.Rosette-place.is-1{order:0;padding-top:14px;grid-template-columns:72px minmax(0,1fr) auto;text-align:left;justify-items:start;align-items:center}
.Rosette-place>.Rosette-ribbon{display:none}
.Rosette-place .Rosette-cover{grid-row:1/3}
}
@media(prefers-reduced-motion:no-preference){.Rosette-entry{transition:transform .15s}.Rosette-entry:hover{transform:translateY(-2px)}}
`;

let done = false;

export default function injectStyles(): void {
  if (done) return;
  done = true;
  const style = document.createElement('style');
  style.id = 'rosette-styles';
  style.textContent = css;
  document.head.appendChild(style);
}
