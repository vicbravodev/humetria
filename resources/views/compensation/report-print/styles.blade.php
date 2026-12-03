.lead { font-size: 10.5pt; color: #3f4d49; margin: 8pt 0 0; }
section { margin-top: 18pt; }
section.page { break-before: page; margin-top: 0; }
.head { break-after: avoid; }
.head h2 { margin: 0 0 3pt; font-size: 13pt; }
.describe { color: #56635f; margin: 0 0 8pt; break-after: avoid; }
.box { border: 0.75pt solid #dce5e2; border-radius: 6pt; padding: 9pt 11pt; break-inside: avoid; }
.box + .box, .box + p, table + p { margin-top: 8pt; }
.grid2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8pt 18pt; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8pt; }
.grid4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8pt; }
.caption { font-size: 7pt; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #56635f; }
.accent { color: var(--primary); }
.small { font-size: 8pt; color: #56635f; margin: 1pt 0 0; }
.figure { font-size: 15pt; font-weight: 700; line-height: 1.15; margin: 3pt 0 2pt; }
.verdict { font-size: 12.5pt; font-weight: 700; line-height: 1.3; margin: 3pt 0; }
.summary .figures { margin-top: 9pt; padding-top: 9pt; border-top: 0.75pt solid #dce5e2; }
.summary .figures .lead-figure { color: var(--primary); }
.summary .more { border-top: 0.75pt solid #dce5e2; margin-top: 8pt; padding-top: 6pt; }
.right { text-align: right; }
.num { text-align: right; white-space: nowrap; }
.meter { display: block; width: 100%; height: 6pt; }
.meter .track { fill: #e6ecea; }
.meter .fill { fill: var(--primary); }
.meter .muted-fill { fill: #9aa9a4; }
.rows { display: grid; gap: 7pt; }
.row3 { display: grid; grid-template-columns: 150pt 1fr 86pt; gap: 10pt; align-items: center; break-inside: avoid; }
.waterfall { display: block; width: 100%; height: auto; }
.waterfall .step { fill: var(--primary); }
.waterfall .down { fill: #bc6a48; }
.waterfall .total { fill: #14211f; }
.waterfall .guide { stroke: #c9d3d0; stroke-width: 0.6; stroke-dasharray: 2 2; }
.waterfall text { font: 9px Figtree, system-ui, sans-serif; fill: #14211f; }
.waterfall text.value { font-weight: 600; }
.steps { border: 0.75pt solid #dce5e2; border-radius: 6pt; list-style: none; margin: 0; padding: 0; }
.step { display: grid; grid-template-columns: 120pt 1fr; gap: 12pt; padding: 7pt 11pt; border-bottom: 0.5pt solid #dce5e2; break-inside: avoid; }
.step:last-child { border-bottom: 0; }
.step h3 { font-size: 9.5pt; margin: 0; display: flex; gap: 6pt; align-items: baseline; }
.step .n { display: inline-flex; width: 13pt; height: 13pt; border-radius: 50%; align-items: center; justify-content: center; font-size: 7.5pt; font-weight: 700; color: #fff; background: var(--primary); flex-shrink: 0; }
.lines div, .facts-inline div { display: flex; justify-content: space-between; gap: 10pt; }
.lines dt { color: #56635f; } .lines dd { margin: 0; font-weight: 600; text-align: right; white-space: nowrap; }
.result { display: flex; justify-content: space-between; gap: 10pt; background: #f1f5f4; border-radius: 4pt; padding: 3pt 7pt; margin-top: 3pt; }
.result b { white-space: nowrap; }
.base { display: flex; flex-wrap: wrap; gap: 4pt 18pt; }
.base dt { font-size: 7.5pt; color: #56635f; } .base dd { margin: 0; font-weight: 600; }
.split { display: grid; grid-template-columns: 1fr 175pt; gap: 10pt; align-items: start; }
.tip { background: #f1f5f4; border-radius: 6pt; padding: 9pt 11pt; break-inside: avoid; }
.tip h3 { font-size: 10pt; margin: 2pt 0 3pt; }
.group h3 { display: flex; justify-content: space-between; font-size: 9.5pt; margin: 0 0 5pt; }
.group + .group { margin-top: 10pt; }
tr.current td { background: #eef6f4; font-weight: 600; }
tr.current td:first-child { border-left: 2.5pt solid #14211f; }
td .meter { margin-top: 2pt; }
.columns { display: block; width: 100%; height: auto; }
.columns rect { fill: var(--primary); }
.columns text { font: 9px Figtree, system-ui, sans-serif; fill: #14211f; }
.columns text.value { font-weight: 600; }
.assumptions div { display: flex; justify-content: space-between; gap: 10pt; padding: 2pt 0; border-top: 0.5pt solid #dce5e2; }
.assumptions dd { margin: 0; font-weight: 600; white-space: nowrap; }
.points b { display: block; }
.caveats { border: 0.75pt solid #dce5e2; border-radius: 6pt; break-inside: avoid; }
td { padding-top: 2pt; padding-bottom: 2pt; }
.caveats p { margin: 0; padding: 6pt 11pt; border-bottom: 0.5pt solid #dce5e2; break-inside: avoid; }
.caveats p:last-child { border-bottom: 0; }
.box.long { break-inside: auto; }
.long dt { break-after: avoid; display: flex; justify-content: space-between; font-weight: 600; margin-top: 6pt; }
.long dd { margin: 1pt 0 0; font-size: 8pt; color: #56635f; }
h3.sub { font-size: 10.5pt; margin: 14pt 0 2pt; break-after: avoid; }
p.sub { margin: 0 0 5pt; color: #56635f; font-size: 8.5pt; break-after: avoid; }
tfoot { display: table-row-group; }
tfoot td { font-weight: 700; border-top: 1pt solid #14211f; border-bottom: 0; }
.cards4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6pt; }
.cards3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6pt; }
.cards4 div, .cards3 div { border: 0.75pt solid #dce5e2; border-radius: 5pt; padding: 6pt 8pt; break-inside: avoid; }
.cards4 dd, .cards3 dd { margin: 2pt 0 0; font-size: 11pt; font-weight: 700; }
.cards4 dt, .cards3 dt { font-size: 7.5pt; color: #56635f; }
.badge { font-size: 7pt; border: 0.75pt solid #9aa9a4; border-radius: 99pt; padding: 0 5pt; margin-left: 4pt; white-space: nowrap; }
