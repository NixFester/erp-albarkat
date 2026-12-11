import{j as t,L as i}from"./app-DMILOjoo.js";import{P as a}from"./printable-surat-jalan-BXibmCmN.js";import{P as n}from"./printer-Clg-SWEQ.js";import"./index-BORTNauO.js";import"./createLucideIcon-DwMO40-H.js";function d({suratJalan:r}){return t.jsxs(t.Fragment,{children:[t.jsx(i,{title:`Surat Jalan ${r.no_surat??""}`}),t.jsx("div",{className:"fixed top-4 right-4 z-50 print:hidden",children:t.jsxs("button",{onClick:()=>window.print(),className:"inline-flex items-center gap-2 rounded-md bg-[#00A000] px-4 py-2 text-sm font-medium text-white shadow hover:opacity-90",children:[t.jsx(n,{className:"h-4 w-4"}),"Cetak Surat Jalan"]})}),t.jsx("div",{className:"py-6 print:py-0",children:t.jsx(a,{suratJalan:r,variant:"screen",withPrint:!0})}),t.jsx("style",{children:`
                html, body, #app { background: #f3f4f6; }
                @media print {
                    html, html.dark, body, #app { background: #fff !important; }
                    body { margin: 0; }
                    .print-container { position: static !important; }
                }
            `})]})}export{d as default};
