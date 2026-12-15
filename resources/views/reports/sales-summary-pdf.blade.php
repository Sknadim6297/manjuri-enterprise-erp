<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Sales Summary</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1, h2 { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #333; padding: 4px; text-align: left; }
        th { background: #f3f3f3; }
        .meta { margin-bottom: 8px; }
    </style>
</head>
<body>
    <h1>MANJURI ENTERPRISE</h1>
    <h2>Sales Summary Report</h2>
    <div class="meta">
        <div>Financial Year: {{ $filters['financial_year'] }}</div>
        <div>Period: {{ $filters['date_from'] }} to {{ $filters['date_to'] }}</div>
    </div>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Invoice</th>
                <th>Party</th>
                <th>Product</th>
                <th>Taxable</th>
                <th>Total GST</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($summary['rows'] as $row)
                <tr>
                    <td>{{ $row['date'] }}</td>
                    <td>{{ $row['invoice_no'] }}</td>
                    <td>{{ $row['party_name'] }}</td>
                    <td>{{ $row['product_details'] }}</td>
                    <td align="right">{{ number_format($row['taxable_amount'], 2) }}</td>
                    <td align="right">{{ number_format($row['total_gst'], 2) }}</td>
                    <td align="right">{{ number_format($row['total_value'], 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p><strong>GST Sales:</strong> ₹{{ number_format($summary['subtotals']['gst_sales'], 2) }}
        | <strong>Non-GST Sales:</strong> ₹{{ number_format($summary['subtotals']['non_gst_sales'], 2) }}
        | <strong>Grand Total:</strong> ₹{{ number_format($summary['grand']['total_value'], 2) }}</p>
</body>
</html>