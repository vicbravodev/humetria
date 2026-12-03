.lead { font-size: 11pt; color: #3f4d49; margin: 8pt 0 0; }
.factsrow { display: grid; grid-template-columns: repeat(4, 1fr); border-top: 0.75pt solid #dce5e2; border-bottom: 0.75pt solid #dce5e2; margin: 10pt 0 0; }
.factsrow div { padding: 6pt 8pt 6pt 0; }
.factsrow dt, .caption { font-size: 7pt; font-weight: 600; letter-spacing: 0.06em; text-transform: uppercase; color: #56635f; }
.factsrow dd { margin: 1pt 0 0; font-weight: 600; }
section { margin-top: 18pt; }
section.page { break-before: page; margin-top: 0; }
.head { display: flex; justify-content: space-between; align-items: baseline; gap: 12pt; break-after: avoid; }
#dominios { break-inside: avoid; }
#areas { break-inside: avoid; }
.whole { break-inside: avoid; margin-top: 18pt; }
section > .whole:first-child { margin-top: 0; }
.head h2 { margin: 0 0 3pt; font-size: 13pt; }
.head span { font-size: 7.5pt; color: #56635f; }
.describe { color: #56635f; margin: 0 0 8pt; break-after: avoid; }
.box { border: 0.75pt solid #dce5e2; border-radius: 6pt; padding: 9pt 11pt; break-inside: avoid; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8pt; }
.grid2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8pt; }
.figure { font-size: 17pt; font-weight: 700; line-height: 1.1; margin: 3pt 0; }
.small { font-size: 8pt; color: #56635f; }
.bar { display: block; width: 100%; height: 8pt; margin: 4pt 0; }
.bar rect, .waffle rect { stroke: #fff; stroke-width: 1; vector-effect: non-scaling-stroke; }
.meter { display: block; width: 100%; height: 4pt; margin: 4pt 0; }
.meter .track { fill: #dce5e2; }
.meter .fill { fill: var(--primary); }
.l0 { fill: #5a9c91; } .l1 { fill: #2b7f74; } .l2 { fill: #a47f2c; } .l3 { fill: #bc6a48; } .l4 { fill: #9a3b26; }
.waffle { display: block; width: 100%; max-width: 230pt; height: auto; margin: 8pt 0; }
.waffle.wide { max-width: 100%; }
.waffle .missing { fill: #fff; stroke: #9aa9a4; stroke-dasharray: 2 1.5; }
.legend { display: flex; flex-wrap: wrap; gap: 3pt 10pt; font-size: 7.5pt; color: #56635f; margin: 0; padding: 0; list-style: none; }
.legend li { display: flex; align-items: center; gap: 3pt; }
.legend svg { width: 6pt; height: 6pt; }
.legend b { color: #14211f; }
.summary { display: grid; grid-template-columns: 1.15fr 1fr; gap: 14pt; margin-top: 8pt; }
.verdict { font-size: 12pt; font-weight: 700; margin: 2pt 0; }
.findings { list-style: none; margin: 4pt 0 0; padding: 0; display: grid; gap: 7pt; }
.findings li { display: grid; grid-template-columns: 14pt 1fr; gap: 6pt; }
.findings .n { display: inline-flex; width: 13pt; height: 13pt; border-radius: 50%; align-items: center; justify-content: center; font-size: 7.5pt; font-weight: 700; color: #fff; }
.findings .risk .n { background: #9a3b26; } .findings .strength .n { background: #2b7f74; }
.pill { display: inline-block; border-radius: 99pt; padding: 1pt 6pt; font-size: 7pt; font-weight: 600; white-space: nowrap; }
.p0 { background: #e9f4f1; color: #0a5a52; } .p1 { background: #dcefea; color: #0a6a60; } .p2 { background: #f6eedc; color: #7a5714; } .p3 { background: #f8e7df; color: #9a4527; } .p4 { background: #f3d8cf; color: #8a2e1c; }
.tone-high { color: #9a4527; } .tone-very_high { color: #8a2e1c; }
.top { display: flex; justify-content: space-between; align-items: start; gap: 6pt; }
.first { border-top: 2.5pt solid #9a3b26; }
.focus h3, .area h3 { font-size: 10.5pt; margin: 4pt 0 1pt; }
.callout { display: flex; gap: 8pt; align-items: baseline; margin-top: 8pt; }
.diverging { display: grid; grid-template-columns: 150pt 1fr 1fr 34pt; align-items: center; column-gap: 0; }
.diverging > * { padding: 1.5pt 0; }
.diverging .heading { border-bottom: 0.75pt solid #dce5e2; padding-bottom: 4pt; font-size: 7.5pt; color: #56635f; }
.right { text-align: right; }
.diverging .axis { border-left: 1.25pt solid #14211f; }
.diverging .category { font-weight: 700; border-top: 0.5pt solid #dce5e2; padding-top: 4pt; }
.diverging .domain { padding-left: 10pt; font-size: 8.5pt; }
.diverging .cat { border-top: 0.5pt solid #dce5e2; padding-top: 4pt; }
.diverging .bar { margin: 0; height: 7pt; }
.diverging .bar.thick { height: 10pt; }
.foot { display: flex; justify-content: space-between; gap: 10pt; border-top: 0.75pt solid #dce5e2; padding-top: 6pt; margin-top: 4pt; flex-wrap: wrap; }
.protected { border: 0.75pt dashed #9aa9a4; border-radius: 6pt; padding: 9pt 11pt; break-inside: avoid; }
.incises { border: 0.75pt solid #dce5e2; border-radius: 6pt; }
.incise { display: grid; grid-template-columns: 34pt 1fr; gap: 8pt; padding: 8pt 11pt; border-bottom: 0.5pt solid #dce5e2; break-inside: avoid; }
.incise:last-child { border-bottom: 0; }
.incise > span { font-weight: 600; color: #56635f; }
.incise h3 { font-size: 10pt; margin: 0 0 3pt; display: flex; justify-content: space-between; gap: 8pt; }
.badge { font-size: 7pt; font-weight: 600; background: #f6eedc; color: #7a5714; border-radius: 99pt; padding: 1pt 6pt; }
.centerfacts { display: grid; grid-template-columns: 95pt 1fr; gap: 1pt 8pt; margin: 0; }
.centerfacts dt { color: #56635f; } .centerfacts dd { margin: 0; }
.program ul { list-style: none; padding: 0; margin: 4pt 0 0; display: grid; gap: 5pt; }
.program .action { border-left: 1.5pt solid #dce5e2; padding-left: 6pt; break-inside: avoid; }
.signature { display: grid; gap: 30pt; margin-top: 14pt; break-inside: avoid; }
.signature div { width: 210pt; border-top: 0.75pt solid #14211f; padding-top: 3pt; font-size: 8pt; }
td.num, th.num { text-align: right; white-space: nowrap; }
tr.final td { font-weight: 700; border-bottom: 1pt solid #14211f; }
tr.category td { background: #f1f5f4; font-weight: 600; }
tr.domain td:first-child { padding-left: 12pt; }
td .pc { display: block; font-size: 7pt; color: #56635f; font-weight: 400; }
.zero { color: #9aa9a4; }
.scale { border: 0.75pt solid #dce5e2; border-radius: 6pt; }
.scale div { display: grid; grid-template-columns: 92pt 1fr; gap: 10pt; padding: 6pt 11pt; border-bottom: 0.5pt solid #dce5e2; break-inside: avoid; }
.scale div:last-child { border-bottom: 0; }
.scale dd { margin: 0; font-size: 8.5pt; }
