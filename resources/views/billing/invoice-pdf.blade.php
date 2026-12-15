<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>{{ $document_title ?? 'TAX INVOICE' }} {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 8mm 8mm 6mm 8mm; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 8px;
            color: #000;
            margin: 0;
            padding: 0;
            background: #fff;
            line-height: 1.35;
        }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 2px 3px; }
        .bordered td, .bordered th { border: 1px solid #000; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .doc-title {
            font-size: 11px;
            font-weight: bold;
            text-align: center;
            letter-spacing: 0.5px;
            padding: 4px 0;
            border: 1px solid #000;
            border-bottom: none;
        }
        .watermark {
            position: fixed;
            top: 40%;
            left: 15%;
            font-size: 42px;
            color: rgba(200, 0, 0, 0.18);
            font-weight: bold;
            transform: rotate(-30deg);
            z-index: -1;
        }
        .amount-words { font-weight: bold; font-size: 8px; }
        .small { font-size: 7px; }
        .sign-block { height: 42px; }
        .no-break { page-break-inside: avoid; }
    </style>
</head>
<body>
    @if($is_cancelled ?? false)
        <div class="watermark">CANCELLED</div>
        @endif

    @php
        $formatDate = fn ($d) => $d ? $d->format('d - m - Y') : '';
        $customer = $invoice->customer;
        $billName = $customer->name ?? '';
        $billAddr = $invoice->billing_address ?: ($customer->address ?? '');
        $shipAddr = $invoice->shipping_address ?: ($customer->delivery_address ?? $billAddr);
        $custGst = $invoice->customer_gstin ?: ($customer->gst_number ?? $customer->gstin ?? '');
        $custState = $invoice->customer_state ?: ($customer->state ?? '');
        $custStateCode = $invoice->customer_state_code ?: ($customer->state_code ?? '');
        $pos = $invoice->place_of_supply ?: $custState;
        $posCode = $invoice->place_of_supply_code ?: $custStateCode;
        $phones = array_values(array_filter([
                trim((string) ($company_phone_1 ?? '')),
                trim((string) ($company_phone_2 ?? '')),
                trim((string) ($company_phone_3 ?? '')),
        ]));
        $phoneLine = count($phones) ? 'PHONE NO. '.implode(' / ', $phones) : '';
        $stateName = trim((string) ($company_state ?? ''));
        $stateCode = trim((string) ($company_state_code ?? ''));
        $stateLine = ($stateName !== '' || $stateCode !== '') ? 'State Name : '.$stateName.', Code : '.$stateCode : '';
        @endphp

    <div class="doc-title">{{ strtoupper($document_title ?? 'TAX INVOICE') }}</div>

    {{-- Company header + meta row 1 --}}
    <table class="bordered" style="border-top:none;">
        <tr>
            <td colspan="5" style="width:50%; border-top:none;">
                <span class="bold" style="font-size:9px;">{{ $company_name ?? 'MANJURI ENTERPRISE' }}</span><br>
            {{ $company_address ?? '' }}<br>
            @if(!empty($company_address_2))
                {{ $company_address_2 }}<br>
            @endif
                @if($phoneLine !== '')
                    {{ $phoneLine }}<br>
                @endif
                @if(!empty($company_email))
                    E-Mail : {{ $company_email }}<br>
                @endif
                GSTIN/UIN: {{ $company_gstin ?? '' }}<br>
                @if($stateLine !== '')
                    {{ $stateLine }}
                @endif
            </td>
            <td colspan="3" style="width:25%; border-top:none;">
                <span class="bold">Invoice No.</span><br>
                {{ $invoice->invoice_number }}
            </td>
            <td colspan="4" style="width:25%; border-top:none;">
                <span class="bold">Dated</span><br>
                {{ $formatDate($invoice->invoice_date) }}
            </td>
        </tr>
        <tr>
            <td colspan="5">
                <span class="bold">Delivery Note</span><br>
                &nbsp;
            </td>
            <td colspan="4">
                <span class="bold">Mode/Terms of Payment</span><br>
                {{ $payment_mode ?? '' }}@if(!empty($payment_terms)) — {{ $payment_terms }}@endif
            </td>
            <td colspan="3">
                <span class="bold">Other References</span><br>
                &nbsp;
            </td>
        </tr>
        <tr>
            <td colspan="5">
                <span class="bold">Reference No. &amp; Date.</span><br>
                {{ $reference_number ?? '' }}
            </td>
            <td colspan="7">
                <span class="bold">Buyer's Order No.</span><br>
                &nbsp;
            </td>
        </tr>
                </table>

    {{-- Consignee + dispatch --}}
    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="5">
                <span class="bold">Consignee (Ship to)</span><br>
                <strong>{{ $billName }}</strong><br>
                {!! nl2br(e($shipAddr)) !!}<br>
                @if($custGst !== '')
                    GSTIN/UIN: {{ $custGst }}<br>
                @endif
                @if($custState !== '' || $custStateCode !== '')
                    State Name : {{ $custState }}, Code : {{ $custStateCode }}<br>
                @endif
                Place of Supply : {{ $pos }}@if($posCode !== '') ({{ $posCode }})@endif
            </td>
            <td colspan="3">
                <span class="bold">Dispatch Doc No.</span><br>
                &nbsp;
            </td>
            <td colspan="4">
                <span class="bold">Delivery Note Date</span><br>
                &nbsp;
            </td>
        </tr>
        <tr>
            <td colspan="5">
                &nbsp;
            </td>
            <td colspan="3">
                <span class="bold">Dispatched through</span><br>
                &nbsp;
            </td>
            <td colspan="4">
                <span class="bold">Destination</span><br>
                {{ $invoice->delivery_details ?? '' }}
            </td>
        </tr>
    </table>

    {{-- Buyer + terms --}}
    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="5">
                <span class="bold">Buyer (Bill to)</span><br>
                <strong>{{ $billName }}</strong><br>
                {!! nl2br(e($billAddr)) !!}<br>
                @if($custGst !== '')
                    GSTIN/UIN: {{ $custGst }}<br>
                @endif
                @if($custState !== '' || $custStateCode !== '')
                    State Name : {{ $custState }}, Code : {{ $custStateCode }}
                @endif
            </td>
            <td colspan="7">
                <span class="bold">Terms of Delivery</span><br>
                &nbsp;
            </td>
        </tr>
    </table>

    {{-- Line items --}}
    <table class="bordered items-table" style="margin-top:-1px;">
        <thead>
            <tr class="center bold">
                <th style="width:4%;">Sl<br>No.</th>
                <th style="width:28%;">Description of Goods</th>
                <th style="width:10%;">HSN/SAC</th>
                <th style="width:11%;">Quantity</th>
                <th style="width:10%;">Rate</th>
                <th style="width:6%;">per</th>
                <th style="width:7%;">Disc. %</th>
                <th style="width:14%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($lineItems as $index => $item)
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td>{{ $item['name'] }}</td>
                    <td class="center">{{ $item['hsn_code'] }}</td>
                    <td class="right">{{ number_format($item['quantity'], 0) }}</td>
                    <td class="right">{{ number_format($item['unit_price'], 2) }}</td>
                    <td class="center">{{ $item['unit'] }}</td>
                    <td class="right">{{ number_format($item['discount_percentage'] ?? 0, 2) }}</td>
                    <td class="right">{{ number_format($item['taxable_amount'] ?? $item['total'], 0) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="center">No items</td></tr>
            @endforelse
            @for($pad = count($lineItems); $pad < 3; $pad++)
                <tr>
                    <td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
                </tr>
            @endfor
        </tbody>
    </table>

    {{-- Taxable subtotal row --}}
    <table class="bordered" style="margin-top:-1px;">
        <tr>
            <td colspan="7" class="right">&nbsp;</td>
            <td class="right">{{ number_format($taxable_total ?? 0, 0) }}</td>
        </tr>
        @if(($show_cgst_sgst ?? false))
            <tr>
                <td colspan="2"></td>
                <td colspan="5" class="right">CGST</td>
                <td class="right">{{ number_format($cgst ?? 0, 0) }}</td>
            </tr>
            <tr>
                <td colspan="2"></td>
                <td colspan="5" class="right">SGST</td>
                <td class="right">{{ number_format($sgst ?? 0, 0) }}</td>
            </tr>
        @endif
        @if($show_igst ?? false)
            <tr>
                <td colspan="2"></td>
                <td colspan="5" class="right">IGST</td>
                <td class="right">{{ number_format($igst ?? 0, 0) }}</td>
            </tr>
        @endif
        @if(($invoice_discount ?? 0) > 0)
            <tr>
                <td colspan="2"></td>
                <td colspan="5" class="right">Discount</td>
                <td class="right">- {{ number_format($invoice_discount, 0) }}</td>
            </tr>
        @endif
        @if(abs($round_off ?? 0) >= 0.005)
            <tr>
                <td colspan="2"></td>
                <td colspan="5" class="right">Round off</td>
                <td class="right">{{ number_format($round_off, 0) }}</td>
            </tr>
        @endif
        <tr class="bold">
            <td colspan="2">Total</td>
            <td colspan="4" class="right">{{ number_format($total_quantity ?? 0, 0) }}</td>
            <td></td>
            <td class="right">{{ number_format($grand_total ?? 0, 0) }}</td>
        </tr>
                </table>

    {{-- Amount in words --}}
    <table class="bordered no-break" style="margin-top:-1px;">
        <tr>
            <td colspan="6">
                <span class="bold">Amount Chargeable (in words)</span><br>
                <span class="amount-words">{{ $amount_in_words ?? '' }}</span>
            </td>
            <td colspan="2" class="right bold small">E. &amp; O.E</td>
        </tr>
    </table>

    {{-- HSN summary --}}
    @if(!empty($hsn_summary) && count($hsn_summary) > 0)
        <table class="bordered no-break" style="margin-top:6px; font-size:7px;">
            <tr class="center bold">
                <td rowspan="2">HSN/SAC</td>
                <td rowspan="2">Taxable Value</td>
                @if($show_cgst_sgst ?? false)
                    <td colspan="2">CGST</td>
                    <td colspan="2">SGST</td>
                @endif
                @if($show_igst ?? false)
                    <td colspan="2">IGST</td>
                @endif
                <td rowspan="2">Total Tax Amount</td>
            </tr>
            <tr class="center bold">
                @if($show_cgst_sgst ?? false)
                    <td>Rate</td><td>Amount</td>
                    <td>Rate</td><td>Amount</td>
                @endif
                @if($show_igst ?? false)
                    <td>Rate</td><td>Amount</td>
    @endif
                    </tr>
            @php $sumTaxable = 0; $sumCgst = 0; $sumSgst = 0; $sumIgst = 0; $sumTax = 0; @endphp
            @foreach($hsn_summary as $row)
                @php
                    $sumTaxable += $row['taxable_value'];
                    $sumCgst += $row['cgst_amount'];
                    $sumSgst += $row['sgst_amount'];
                    $sumIgst += $row['igst_amount'];
                    $sumTax += $row['total_tax'];
                @endphp
                <tr>
                    <td class="center">{{ $row['hsn_code'] }}</td>
                    <td class="right">{{ number_format($row['taxable_value'], 0) }}</td>
                    @if($show_cgst_sgst ?? false)
                        <td class="right">{{ number_format((float) $row['cgst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format($row['cgst_amount'], 0) }}</td>
                        <td class="right">{{ number_format((float) $row['sgst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format($row['sgst_amount'], 0) }}</td>
                    @endif
                    @if($show_igst ?? false)
                        <td class="right">{{ number_format((float) $row['igst_rate'], 2) }}%</td>
                        <td class="right">{{ number_format($row['igst_amount'], 0) }}</td>
                    @endif
                    <td class="right">{{ number_format($row['total_tax'], 0) }}</td>
                        </tr>
                    @endforeach
            <tr class="bold">
                <td>Total</td>
                <td class="right">{{ number_format($sumTaxable, 0) }}</td>
                @if($show_cgst_sgst ?? false)
                    <td></td>
                    <td class="right">{{ number_format($sumCgst, 0) }}</td>
                    <td></td>
                    <td class="right">{{ number_format($sumSgst, 0) }}</td>
                @endif
                @if($show_igst ?? false)
                    <td></td>
                    <td class="right">{{ number_format($sumIgst, 0) }}</td>
                @endif
                <td class="right">{{ number_format($sumTax, 0) }}</td>
            </tr>
            @if(!empty($tax_amount_in_words))
                <tr>
                    <td colspan="8">
                        Tax Amount (in words) : {{ $tax_amount_in_words }}
                    </td>
                </tr>
            @endif
            </table>
    @endif

    {{-- Footer --}}
    <table class="bordered no-break" style="margin-top:6px;">
        <tr>
            <td colspan="5">
                Company's PAN : {{ $company_pan ?? '' }}
            </td>
            <td colspan="3" class="right bold">
                for {{ $company_name ?? 'MANJURI ENTERPRISE' }}
            </td>
        </tr>
        <tr>
            <td colspan="5">
                <span class="bold">Declaration</span><br>
                {{ $company_declaration ?? 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.' }}
            </td>
            <td colspan="3" class="center">
                <div class="sign-block"></div>
                {{ $authorised_signatory_label ?? 'Authorised Signatory' }}
            </td>
        </tr>
        @if(!empty($company_jurisdiction))
            <tr>
                <td colspan="8" class="center bold small">{{ strtoupper($company_jurisdiction) }}</td>
            </tr>
        @endif
        <tr>
            <td colspan="8" class="center small">This is a Computer Generated Invoice</td>
        </tr>
    </table>
</body>
</html>