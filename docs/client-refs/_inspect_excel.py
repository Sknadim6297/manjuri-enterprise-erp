"""One-off inspection script for MANJURI Excel workbook."""
from __future__ import annotations

import json
import sys
from datetime import date, datetime, time
from decimal import Decimal
from pathlib import Path

from openpyxl import load_workbook
from openpyxl.utils import get_column_letter

XLSX = Path(r"c:\xampp\htdocs\manjuri_enterprise\docs\client-refs\MANJURI_SALES_PURCHASE_26-27.xlsx")
OUT = Path(r"c:\xampp\htdocs\manjuri_enterprise\docs\client-refs\invoice-template-inspection.md")


def fmt_val(v):
    if v is None:
        return None
    if isinstance(v, (datetime, date, time)):
        return v.isoformat(sep=" ") if isinstance(v, datetime) else v.isoformat()
    if isinstance(v, Decimal):
        return float(v)
    if isinstance(v, float):
        s = repr(v)
        if len(s) > 20:
            return v
    return v


def cell_str(v) -> str:
    if v is None:
        return ""
    if isinstance(v, float) and v == int(v) and abs(v) < 1e15:
        return str(int(v))
    return str(v)


def paper_size_name(code):
    names = {
        1: "Letter",
        5: "Legal",
        8: "A3",
        9: "A4",
        11: "A5",
        12: "B4",
        13: "B5",
    }
    return names.get(code, f"code={code}")


def orientation_name(code):
    if code in ("portrait", "landscape"):
        return code
    return str(code)


def page_setup_md(ws, sheet_name: str) -> list[str]:
    lines = [f"### Page setup — `{sheet_name}`"]
    ps = ws.page_setup
    pm = ws.page_margins
    lines.append(f"- **Paper size:** {paper_size_name(ps.paperSize)}")
    lines.append(f"- **Orientation:** {orientation_name(ps.orientation)}")
    lines.append(f"- **Scale / fit:** scale={ps.scale!r}, fitToWidth={ps.fitToWidth!r}, fitToHeight={ps.fitToHeight!r}")
    lines.append(
        f"- **Margins (inches):** left={pm.left}, right={pm.right}, top={pm.top}, bottom={pm.bottom}, "
        f"header={pm.header}, footer={pm.footer}"
    )
    lines.append(f"- **Print area:** {ws.print_area!r}")
    lines.append(f"- **Rows to repeat at top:** {ws.print_title_rows!r}")
    lines.append(f"- **Cols to repeat at left:** {ws.print_title_cols!r}")
    return lines


def find_sheet(wb, *candidates):
    names_upper = {n.upper().strip(): n for n in wb.sheetnames}
    for c in candidates:
        if c.upper() in names_upper:
            return wb[names_upper[c.upper()]]
    for n in wb.sheetnames:
        if any(c.upper() in n.upper() for c in candidates):
            return wb[n]
    return None


def non_empty_cells(ws, max_row=None, max_col=None):
    mr = max_row or ws.max_row or 1
    mc = max_col or ws.max_column or 1
    rows = []
    for r in range(1, mr + 1):
        for c in range(1, mc + 1):
            cell = ws.cell(row=r, column=c)
            v = cell.value
            if v is not None and str(v).strip() != "":
                rows.append((cell.coordinate, fmt_val(v), cell.data_type))
    return rows


def merged_ranges(ws):
    return [str(m) for m in ws.merged_cells.ranges]


def col_widths(ws, max_col=None):
    mc = max_col or ws.max_column or 1
    out = {}
    for c in range(1, mc + 1):
        letter = get_column_letter(c)
        dim = ws.column_dimensions.get(letter)
        if dim and dim.width is not None:
            out[letter] = dim.width
    return out


def row_heights(ws, max_row=None):
    mr = max_row or ws.max_row or 1
    out = {}
    for r in range(1, mr + 1):
        dim = ws.row_dimensions.get(r)
        if dim and dim.height is not None:
            out[r] = dim.height
    return out


def find_key_labels(ws, keywords):
    hits = []
    for row in ws.iter_rows():
        for cell in row:
            if cell.value is None:
                continue
            text = str(cell.value).upper()
            for kw in keywords:
                if kw.upper() in text:
                    hits.append((cell.coordinate, str(cell.value), kw))
                    break
    return hits


def invoice_sample(ws, invoice_no_hint="1/26-27"):
    sample = {
        "invoice_ref_cells": [],
        "raw_cashew_rows": [],
        "nearby_block": [],
    }
    target_row = None
    for row in ws.iter_rows():
        for cell in row:
            if cell.value is None:
                continue
            s = str(cell.value).strip()
            if invoice_no_hint in s or s == invoice_no_hint:
                sample["invoice_ref_cells"].append((cell.coordinate, s))
                target_row = cell.row
            if "RAW CASHEW" in s.upper():
                row_num = cell.row
                row_vals = {
                    get_column_letter(col): ws.cell(row=row_num, column=col).value
                    for col in range(1, (ws.max_column or 1) + 1)
                    if ws.cell(row=row_num, column=col).value is not None
                }
                row_vals["_row"] = row_num
                row_vals["_coord"] = cell.coordinate
                sample["raw_cashew_rows"].append(row_vals)

    if target_row:
        r0 = max(1, target_row - 3)
        r1 = min(ws.max_row or target_row, target_row + 25)
        for r in range(r0, r1 + 1):
            line = {}
            for c in range(1, (ws.max_column or 1) + 1):
                v = ws.cell(row=r, column=c).value
                if v is not None and str(v).strip():
                    line[get_column_letter(c)] = fmt_val(v)
            if line:
                sample["nearby_block"].append({"row": r, "cells": line})
    return sample


def sales_purchase_section(ws, name: str) -> list[str]:
    lines = [f"## {name} sheet", ""]
    if ws is None:
        lines.append("*Sheet not found.*")
        return lines

    lines.append(f"- **Dimensions:** max_row={ws.max_row}, max_column={ws.max_column}")
    lines.append(f"- **Used range:** {ws.calculate_dimension()}")
    lines.append("")

    # Row 1 is the header when column A is DATE (this workbook's convention)
    a1 = ws.cell(1, 1).value
    if a1 is not None and str(a1).strip().upper() == "DATE":
        header_row = 1
    else:
        header_row = 1
        best_count = 0
        for r in range(1, min(20, (ws.max_row or 1) + 1)):
            vals = [ws.cell(r, c).value for c in range(1, (ws.max_column or 1) + 1)]
            non_empty = [v for v in vals if v is not None and str(v).strip()]
            if len(non_empty) >= best_count:
                best_count = len(non_empty)
                header_row = r

    lines.append(f"### Column headers (row {header_row})")
    headers = []
    for c in range(1, (ws.max_column or 1) + 1):
        v = ws.cell(header_row, c).value
        if v is not None and str(v).strip():
            headers.append((get_column_letter(c), str(v).strip()))
    for col, h in headers:
        lines.append(f"- **{col}:** {h}")
    lines.append("")

    lines.append("### First data rows (up to 8 rows after header)")
    for r in range(header_row + 1, min(header_row + 9, (ws.max_row or 1) + 1)):
        row_data = {}
        for c in range(1, (ws.max_column or 1) + 1):
            v = ws.cell(r, c).value
            if v is not None and str(v).strip():
                row_data[get_column_letter(c)] = cell_str(v)
        if row_data:
            lines.append(f"- **Row {r}:** `{json.dumps(row_data, ensure_ascii=False)}`")
    lines.append("")

    # Monthly summary structure
    month_keywords = [
        "JANUARY", "FEBRUARY", "MARCH", "APRIL", "MAY", "JUNE",
        "JULY", "AUGUST", "SEPTEMBER", "OCTOBER", "NOVEMBER", "DECEMBER",
        "TOTAL", "NON GST", "GST SALES", "GST PURCHASE", "SUMMARY", "SUMMERY",
    ]
    summary_hits = find_key_labels(ws, month_keywords)
    lines.append("### Monthly / summary labels (sample)")
    seen = set()
    for coord, text, _ in summary_hits[:80]:
        key = (coord, text)
        if key in seen:
            continue
        seen.add(key)
        lines.append(f"- **{coord}:** {text}")
    if len(summary_hits) > 80:
        lines.append(f"- *(… {len(summary_hits) - 80} more summary-related cells)*")
    lines.append("")
    lines.extend(page_setup_md(ws, name))
    lines.append("")
    return lines


def main():
    if not XLSX.exists():
        print(f"Missing: {XLSX}", file=sys.stderr)
        sys.exit(1)

    wb = load_workbook(XLSX, data_only=True)
    lines = [
        "# MANJURI SALES PURCHASE 26-27 — Workbook inspection",
        "",
        f"**Source file:** `{XLSX}`",
        f"**Generated:** {datetime.now().isoformat(timespec='seconds')}",
        "",
        "## 1. Sheet names",
        "",
    ]
    for i, name in enumerate(wb.sheetnames, 1):
        ws = wb[name]
        lines.append(f"{i}. **{name}** — rows={ws.max_row}, cols={ws.max_column}, dimension=`{ws.calculate_dimension()}`")
    lines.append("")

    inv_ws = find_sheet(wb, "INVOICE", "Invoice", "TAX INVOICE")
    lines.append("## 2. INVOICE sheet")
    lines.append("")
    if inv_ws is None:
        lines.append("*INVOICE sheet not found; listing first sheet for reference.*")
        inv_ws = wb[wb.sheetnames[0]]
        lines.append(f"*Using sheet:* `{inv_ws.title}`")
        lines.append("")

    inv_name = inv_ws.title
    lines.append(f"- **Sheet title used:** `{inv_name}`")
    lines.append(f"- **Dimensions:** max_row={inv_ws.max_row}, max_column={inv_ws.max_column}")
    lines.append(f"- **Used range:** `{inv_ws.calculate_dimension()}`")
    lines.append("")

    mr, mc = inv_ws.max_row or 1, inv_ws.max_column or 1
    lines.append("### Merged cell ranges")
    merges = merged_ranges(inv_ws)
    if merges:
        for m in merges:
            lines.append(f"- `{m}`")
    else:
        lines.append("- *(none)*")
    lines.append("")

    lines.append("### Column widths (explicit)")
    widths = col_widths(inv_ws, mc)
    if widths:
        for letter in sorted(widths.keys(), key=lambda x: (len(x), x)):
            lines.append(f"- **{letter}:** {widths[letter]}")
    else:
        lines.append("- *(no explicit widths — Excel defaults)*")
    lines.append("")

    lines.append("### Row heights (explicit)")
    heights = row_heights(inv_ws, mr)
    if heights:
        for r in sorted(heights.keys()):
            lines.append(f"- **Row {r}:** {heights[r]}")
    else:
        lines.append("- *(no explicit heights — Excel defaults)*")
    lines.append("")

    keywords = [
        "TAX INVOICE", "GSTIN", "INVOICE", "MANJURI", "ENTERPRISE",
        "HSN", "CGST", "SGST", "IGST", "TOTAL", "BANK", "AUTHORISED",
        "DESCRIPTION", "QTY", "RATE", "AMOUNT", "RAW CASHEW",
    ]
    lines.append("### Key labels")
    for coord, text, matched in find_key_labels(inv_ws, keywords):
        lines.append(f"- **{coord}** ({matched}): {text[:200]}")
    lines.append("")

    lines.append("### All non-empty cells (coordinate → value)")
    lines.append("")
    lines.append("| Cell | Value |")
    lines.append("|------|-------|")
    for coord, val, _ in non_empty_cells(inv_ws, mr, mc):
        disp = cell_str(val).replace("|", "\\|").replace("\n", " ")
        if len(disp) > 120:
            disp = disp[:117] + "..."
        lines.append(f"| {coord} | {disp} |")
    lines.append("")

    sample = invoice_sample(inv_ws, "1/26-27")
    lines.append("### Sample — invoice `1/26-27` and RAW CASHEW NUT")
    lines.append("")
    lines.append("**Invoice number references:**")
    if sample["invoice_ref_cells"]:
        for coord, s in sample["invoice_ref_cells"]:
            lines.append(f"- {coord}: `{s}`")
    else:
        lines.append("- *No cell containing `1/26-27` found.*")
    lines.append("")
    lines.append("**RAW CASHEW line(s):**")
    if sample["raw_cashew_rows"]:
        for block in sample["raw_cashew_rows"]:
            lines.append(f"- Row {block.get('_row')} ({block.get('_coord')}):")
            lines.append(f"  ```json\n  {json.dumps({k: v for k, v in block.items() if not str(k).startswith('_')}, ensure_ascii=False, indent=2)}\n  ```")
    else:
        lines.append("- *No RAW CASHEW line found.*")
    lines.append("")
    if sample["nearby_block"]:
        lines.append("**Context rows around invoice reference:**")
        for item in sample["nearby_block"]:
            lines.append(f"- Row {item['row']}: `{json.dumps(item['cells'], ensure_ascii=False)}`")
    lines.append("")

    lines.extend(page_setup_md(inv_ws, inv_name))
    lines.append("")

    sales_ws = find_sheet(wb, "SALES")
    purchase_ws = find_sheet(wb, "PURCHASE")
    lines.append("## 3. SALES and PURCHASE sheets")
    lines.append("")
    lines.extend(sales_purchase_section(sales_ws, sales_ws.title if sales_ws else "SALES"))
    lines.extend(sales_purchase_section(purchase_ws, purchase_ws.title if purchase_ws else "PURCHASE"))

    lines.append("### SALES row for invoice `1/26-27` (line-item register)")
    lines.append("")
    if sales_ws:
        row_vals = {}
        for c in range(1, (sales_ws.max_column or 1) + 1):
            v = sales_ws.cell(2, c).value
            if v is not None and str(v).strip():
                h = sales_ws.cell(1, c).value
                key = str(h).strip() if h else get_column_letter(c)
                row_vals[key] = fmt_val(v)
        lines.append(f"- **Row 2:** `{json.dumps(row_vals, ensure_ascii=False)}`")
        lines.append(
            "- *Note:* The **INVOICE** template block in this file shows sample invoice **2/26-27** (ARATRIKA); "
            "**1/26-27** appears on **SALES** row 2 (RAHUL CASHEW PROCESSING, RAW CASHEW via product column)."
        )
    else:
        lines.append("- *SALES sheet missing.*")
    lines.append("")

    lines.append("## 4. Reference images — Sales/Purchase summary 2021-22")
    lines.append("")
    lines.append("Found in `C:\\Users\\USER3\\Downloads` (WhatsApp images dated 2026-12-15); copied to `docs/client-refs/`:")
    lines.append("")
    refs = [
        ("purchase-summary-2021-22-part1.jpeg", "PURCHASE SUMMERY FOR THE YEAR 2021-22 (Apr–Aug)"),
        ("purchase-summary-2021-22-part2.jpeg", "Purchase monthly totals Sep–Mar + year totals"),
        ("sales-summary-2021-22.jpeg", "SALES SUMMERY FOR THE YEAR 2021-22"),
    ]
    base = Path(r"c:\xampp\htdocs\manjuri_enterprise\docs\client-refs")
    for fname, desc in refs:
        fp = base / fname
        lines.append(f"- `{fp}` — {desc}")
    lines.append("")
    lines.append("**Desktop (`C:\\Users\\USER3\\Desktop`):** no PNG/JPG files found matching sales/purchase summary screenshots.")
    lines.append("")

    lines.append("## 5. Page setup — all sheets")
    lines.append("")
    for name in wb.sheetnames:
        lines.extend(page_setup_md(wb[name], name))
        lines.append("")

    OUT.write_text("\n".join(lines), encoding="utf-8")
    print(f"Wrote {OUT} ({OUT.stat().st_size} bytes)")


if __name__ == "__main__":
    main()