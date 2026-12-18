<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>PURCHASE INVOICE {{ $purchaseBill->po_number }}</title>
    <style>
        @page { margin: 8mm 8mm 6mm 8mm; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 8px;
            color: #111827;
            margin: 0;
            padding: 0;
            background: #fff;
            line-height: 1.32;
        }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 2px 3px; }
        .bordered td, .bordered th { border: 1px solid #000; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .doc-title {
            font-size: 12px;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.5px;
            padding: 5px 0;
            border: 1px solid #000;
            border-bottom: none;
        }
        .company-name { font-size: 10px; font-weight: bold; }
        .logo { height: 42px; max-width: 110px; object-fit: contain; }
        .amount-words { font-weight: bold; }
        .small { font-size: 7px; }
        .sign-block { height: 44px; }
        .no-break { page-break-inside: avoid; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .watermark {
            position: fixed;
            top: 42%;
            left: 17%;
            font-size: 42px;
            color: rgba(180, 30, 30, 0.16);
            font-weight: bold;
            transform: rotate(-30deg);
            z-index: -1;
        }
        .items-table th { font-size: 7px; text-align: center; }
        .items-table td { height: 21px; }
    </style>
</head>
<body>
    @if($is_cancelled ?? false)
        <div class="watermark">CANCELLED</div>
    @endif

    @php
        $formatDate = fn ($d) => $d ? $d->format('d-m-Y') : '';
        $phones = array_values(array_filter([
            trim((string) ($company_phone_1 ?? '')),
            trim((string) ($company_phone_2 ?? '')),
            trim((string) ($company_phone_3 ?? '')),
        ]));
        $phoneLine = count($phones) ? 'Phone: '.implode(' / ', $phones) : '';
        $stateLine = trim((string) ($company_state ?? '')) !== ''
            ? 'State Name: '.$company_state.', Code: '.($company_state_code ?? '')
            : '';
        $supplierName = $purchaseBill->vendor->name ?? 'Supplier';
    @endphp

    <div class="doc-title">PURCHASE INVOICE</div>

    <table class="bordered" style="border-top:none;">
        <tr>
            <td colspan="5" style="width:58%;">
                @if(!empty($companyLogo) && file_exists($companyLogo))
                    <img class="logo" src="{{ $companyLogo }}" alt="Company Logo"><br>
                @endif
                <span class="company-name">{{ $company_name ?? 'MANJURI ENTERPRISE' }}</span><br>
                {{ $company_address ?? '' }}<br>
                @if(!empty($company_address_2)) {{ $company_address_2 }}<br> @endif
                @if($phoneLine !== '') {{ $phoneLine }}<br> @endif
                @if(!empty($company_email)) Email: {{ $company_email }}<br> @endif
                GSTIN/UIN: {{ $company_gstin ?? '' }}<br>
                @if($stateLine !== '') {{ $stateLine }} @endif
            </td>
            <td colspan="5" style="width:42%; padding:0;">
                <table style="width:100%;">
                    <tr>
                        <td style="border-bottom:1px solid #000;"><span class="bold">Purchase Bill No.</span><br>{{ $purchaseBill->po_number }}</td>
                    </tr>
                    <tr>
                        <td style="border-bottom:1px solid #000;"><span class="bold">Purchase Date</span><br>{{ $formatDate($purchaseBill->po_date) }}</td>
                    </tr>
                    <tr>
                        <td style="border-bottom:1px solid #000;"><span class="bold">Supplier Invoice No.</span><br>{{ $purchaseBill->supplier_invoice_number ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td><span class="bold">Supplier Invoice Date</span><br>{{ $formatDate($purchaseBill->supplier_invoice_date) ?: '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="5" style="width:50%;">
                <span class="bold">Supplier (Seller)</span><br>
                <strong>{{ $supplierName }}</strong><br>
                {!! nl2br(e($supplierAddress)) !!}<br>
                @if($supplierGstin !== '') GSTIN/UIN: {{ $supplierGstin }}<br> @endif
                @if($supplierState !== '' || $supplierStateCode !== '')
                    State Name: {{ $supplierState }}@if($supplierStateCode !== '') , Code: {{ $supplierStateCode }} @endif
                @endif
            </td>
            <td colspan="5" style="width:50%;">
                <span class="bold">Buyer / Company</span><br>
                <strong>{{ $company_name ?? 'MANJURI ENTERPRISE' }}</strong><br>
                {{ $company_address ?? '' }}<br>
                @if(!empty($company_address_2)) {{ $company_address_2 }}<br> @endif
                GSTIN/UIN: {{ $company_gstin ?? '' }}<br>
                @if($stateLine !== '') {{ $stateLine }} @endif
            </td>
        </tr>
    </table>

    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="5" style="width:50%;">
                <span class="bold">Place of Supply</span><br>
                {{ $purchaseBill->place_of_supply ?: '-' }}@if(!empty($purchaseBill->place_of_supply_code)) ({{ $purchaseBill->place_of_supply_code }})@endif
            </td>
            <td colspan="5" style="width:50%;">
                <span class="bold">Delivery Address</span><br>
                {!! nl2br(e($purchaseBill->deliver_address ?: ($purchaseBill->vendor_address ?? '-'))) !!}
            </td>
        </tr>
    </table>

    <table class="bordered items-table" style="margin-top:-1px;">
        <thead>
            <tr class="bold">
                <th style="width:4%;">Sl<br>No.</th>
                <th style="width:21%;">Product Name</th>
                <th style="width:8%;">HSN/SAC</th>
                <th style="width:8%;">Qty</th>
                <th style="width:7%;">Unit</th>
                <th style="width:10%;">Purchase<br>Rate</th>
                <th style="width:8%;">Disc. %</th>
                <th style="width:12%;">Taxable<br>Amount</th>
                <th style="width:8%;">GST %</th>
                <th style="width:14%;">Total<br>Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lineItems as $index => $item)
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td>{{ $item['name'] }}</td>
                    <td class="center">{{ $item['hsn_code'] ?: '-' }}</td>
                    <td class="right">{{ rtrim(rtrim(number_format((float) $item['quantity'], 3, '.', ''), '0'), '.') }}</td>
                    <td class="center">{{ $item['unit'] ?: '-' }}</td>
                    <td class="right">{{ number_format((float) $item['unit_price'], 2) }}</td>
                    <td class="right">{{ number_format((float) $item['discount_percentage'], 2) }}</td>
                    <td class="right">{{ number_format((float) $item['taxable_amount'], 2) }}</td>
                    <td class="right">{{ number_format((float) $item['gst_rate'], 2) }}</td>
                    <td class="right">{{ number_format((float) $item['total'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="center">No items</td></tr>
            @endforelse
            @for($pad = count($lineItems); $pad < 3; $pad++)
                <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>

    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="8" class="right">Subtotal</td>
            <td colspan="2" class="right">{{ number_format((float) $subtotal, 2) }}</td>
        </tr>
        @if(abs((float) $discount) >= 0.005)
            <tr>
                <td colspan="8" class="right">Discount</td>
                <td colspan="2" class="right">- {{ number_format((float) $discount, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td colspan="8" class="right">Taxable Amount</td>
            <td colspan="2" class="right">{{ number_format((float) $taxable_total, 2) }}</td>
        </tr>
        @if(($show_cgst_sgst ?? false))
            <tr>
                <td colspan="8" class="right">CGST</td>
                <td colspan="2" class="right">{{ number_format((float) $cgst, 2) }}</td>
            </tr>
            <tr>
                <td colspan="8" class="right">SGST</td>
                <td colspan="2" class="right">{{ number_format((float) $sgst, 2) }}</td>
            </tr>
        @endif
        @if(($show_igst ?? false))
            <tr>
                <td colspan="8" class="right">IGST</td>
                <td colspan="2" class="right">{{ number_format((float) $igst, 2) }}</td>
            </tr>
        @endif
        @if(abs((float) $delivery_charges) >= 0.005)
            <tr>
                <td colspan="8" class="right">Delivery Charges</td>
                <td colspan="2" class="right">{{ number_format((float) $delivery_charges, 2) }}</td>
            </tr>
        @endif
        @if(abs((float) $tcs) >= 0.005)
            <tr>
                <td colspan="8" class="right">TCS</td>
                <td colspan="2" class="right">{{ number_format((float) $tcs, 2) }}</td>
            </tr>
        @endif
        @if(abs((float) $round_off) >= 0.005)
            <tr>
                <td colspan="8" class="right">Round Off</td>
                <td colspan="2" class="right">{{ number_format((float) $round_off, 2) }}</td>
            </tr>
        @endif
        <tr class="bold">
            <td colspan="7">Total Quantity: {{ rtrim(rtrim(number_format((float) $total_quantity, 3, '.', ''), '0'), '.') }}</td>
            <td colspan="1" class="right">Grand Total</td>
            <td colspan="2" class="right">{{ number_format((float) $grand_total, 2) }}</td>
        </tr>
    </table>

    <table class="bordered no-break" style="margin-top:-1px;">
        <tr>
            <td colspan="8">
                <span class="bold">Amount in Words</span><br>
                <span class="amount-words">{{ $amount_in_words }}</span>
            </td>
            <td colspan="2" class="right bold small">INTERNAL RECORD</td>
        </tr>
    </table>

    @if(!empty($hsn_summary) && count($hsn_summary) > 0)
        <table class="bordered no-break" style="margin-top:6px; font-size:7px;">
            <tr class="center bold">
                <td rowspan="2">HSN/SAC</td>
                <td rowspan="2">Taxable Value</td>
                @if($show_cgst_sgst ?? false)
                    <td colspan="2">CGST</td><td colspan="2">SGST</td>
                @endif
                @if($show_igst ?? false)
                    <td colspan="2">IGST</td>
                @endif
                <td rowspan="2">Total Tax</td>
            </tr>
            <tr class="center bold">
                @if($show_cgst_sgst ?? false)
                    <td>Rate</td><td>Amount</td><td>Rate</td><td>Amount</td>
                @endif
                @if($show_igst ?? false)
                    <td>Rate</td><td>Amount</td>
                @endif
            </tr>
            @foreach($hsn_summary as $row)
                <tr>
                    <td class="center">{{ $row['hsn_code'] }}</td>
                    <td class="right">{{ number_format((float) $row['taxable_value'], 2) }}</td>
                    @if($show_cgst_sgst ?? false)
                        <td class="right">{{ number_format((float) $row['cgst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format((float) $row['cgst_amount'], 2) }}</td>
                        <td class="right">{{ number_format((float) $row['sgst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format((float) $row['sgst_amount'], 2) }}</td>
                    @endif
                    @if($show_igst ?? false)
                        <td class="right">{{ number_format((float) $row['igst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format((float) $row['igst_amount'], 2) }}</td>
                    @endif
                    <td class="right">{{ number_format((float) $row['total_tax'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <table class="bordered no-break" style="margin-top:6px;">
        <tr>
            <td colspan="5">
                <span class="bold">Terms</span><br>
                {{ $purchaseBill->terms ?: 'N/A' }}
            </td>
            <td colspan="5" class="right bold">
                for {{ $company_name ?? 'MANJURI ENTERPRISE' }}
                <div class="sign-block"></div>
                Authorised Signatory
            </td>
        </tr>
        @if(!empty($purchaseBill->notes))
            <tr><td colspan="10"><span class="bold">Notes:</span> {{ $purchaseBill->notes }}</td></tr>
        @endif
        <tr>
            <td colspan="10" class="center small">
                This document is an internal purchase record and not a replacement for the supplier's original statutory tax invoice.
            </td>
        </tr>
    </table>
</body>
</html>
