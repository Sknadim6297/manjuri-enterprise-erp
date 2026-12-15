import { useEffect, useMemo, useCallback, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import SidebarLayout from '@/Layouts/SidebarLayout';
import { ArrowLeftIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
import { route } from '@/utils/route';

const ZERO_CLASSIFICATIONS = new Set(['exempted', 'exempt', 'nil_rated', 'non_gst']);

const normalizeClassification = (value) => {
    const v = String(value || 'taxable').toLowerCase().trim();
    if (v === 'exempt') return 'exempted';
    if (v === 'nil' || v === 'nil-rated') return 'nil_rated';
    return v || 'taxable';
};

const isZeroRated = (classification) => ZERO_CLASSIFICATIONS.has(normalizeClassification(classification));

const roundToTwo = (value) => Math.round((parseFloat(value) || 0) * 100) / 100;

const formatCurrency = (value) => {
    const amount = parseFloat(value || 0);
    if (!Number.isFinite(amount)) {
        return '₹0.00';
    }
    return `₹${amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};

const padStateCode = (code) => {
    const digits = String(code || '').replace(/\D/g, '');
    if (!digits) return '';
    return digits.padStart(2, '0').slice(0, 2);
};

const resolveRatesFromProduct = (product) => {
    const master = product?.gst_master || product?.gstMaster || null;
    const classification = normalizeClassification(product?.gst_classification || master?.classification);
    const gstPercentage = parseFloat(product?.gst_percentage ?? master?.gst_percentage ?? 0) || 0;
    let cgst = parseFloat(master?.cgst_percentage ?? 0) || 0;
    let sgst = parseFloat(master?.sgst_percentage ?? 0) || 0;
    let igst = parseFloat(master?.igst_percentage ?? 0) || 0;

    if (gstPercentage > 0 && cgst <= 0 && sgst <= 0 && igst <= 0) {
        cgst = roundToTwo(gstPercentage / 2);
        sgst = roundToTwo(gstPercentage - cgst);
        igst = gstPercentage;
    }

    return { classification, gstPercentage, cgst, sgst, igst, master };
};

const calculateLineTax = (row, supplyType) => {
    const quantity = parseFloat(row.quantity) || 0;
    const unitPrice = parseFloat(row.unit_price) || 0;
    const gross = roundToTwo(quantity * unitPrice);
    let discountAmount = parseFloat(row.discount_amount) || 0;
    const discountPercent = parseFloat(row.discount_percentage) || 0;
    if (discountAmount <= 0 && discountPercent > 0) {
        discountAmount = roundToTwo((gross * discountPercent) / 100);
    }
    if (discountAmount > gross) {
        discountAmount = gross;
    }
    const taxable = roundToTwo(gross - discountAmount);
    const classification = normalizeClassification(row.gst_classification);

    if (isZeroRated(classification)) {
        return {
            gross,
            discountAmount,
            taxable,
            exempted: taxable,
            taxableTaxable: 0,
            cgst: 0,
            sgst: 0,
            igst: 0,
            totalGst: 0,
            lineTotal: taxable,
        };
    }

    const rates = resolveRatesFromProduct({
        gst_classification: classification,
        gst_percentage: row.gst_percentage,
        gst_master: row.gst_master,
        gstMaster: row.gst_master,
    });

    let cgst = 0;
    let sgst = 0;
    let igst = 0;
    let cgstRate = rates.cgst;
    let sgstRate = rates.sgst;
    let igstRate = rates.igst > 0 ? rates.igst : rates.gstPercentage;

    if (supplyType === 'intra') {
        if (cgstRate <= 0 && sgstRate <= 0 && rates.gstPercentage > 0) {
            cgstRate = roundToTwo(rates.gstPercentage / 2);
            sgstRate = roundToTwo(rates.gstPercentage - cgstRate);
        }
        cgst = roundToTwo((taxable * cgstRate) / 100);
        sgst = roundToTwo((taxable * sgstRate) / 100);
    } else {
        igst = roundToTwo((taxable * igstRate) / 100);
    }

    const totalGst = roundToTwo(cgst + sgst + igst);

    return {
        gross,
        discountAmount,
        taxable,
        exempted: 0,
        taxableTaxable: taxable,
        cgst,
        sgst,
        igst,
        totalGst,
        lineTotal: roundToTwo(taxable + totalGst),
        cgstRate,
        sgstRate,
        igstRate,
    };
};

const toDateInput = (value) => {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    return date.toISOString().split('T')[0];
};

export default function Edit({
    invoice,
    customers = [],
    categories,
    units = [],
    billingCompanies = [],
    defaultCompanyId = '',
    companyAddressOptions = [],
    companyStateCode = '',
    flash,
}) {
    const mapInvoiceProductItems = () =>
        (invoice.product_items || []).map((item) => ({
            category_id: item.category_id ? String(item.category_id) : '',
            item_id: item.item_id ? String(item.item_id) : String(item.stock?.item_id || ''),
            stock_id: item.stock_id ? String(item.stock_id) : '',
            unit_id: item.unit_id ? String(item.unit_id) : '',
            quantity: item.quantity != null ? String(item.quantity) : '1',
            unit_price: item.unit_price != null ? String(item.unit_price) : '',
            discount_percentage: item.discount_percentage != null ? String(item.discount_percentage) : '',
            discount_amount: item.discount_amount != null ? String(item.discount_amount) : '',
            hsn_code: item.hsn_code || '',
            gst_classification: item.gst_classification || '',
            available_stock: parseFloat(item.stock?.quantity_on_hand || 0),
            stock_warning: false,
            line_total: parseFloat(item.total || 0),
            original_stock_id: item.stock_id ? String(item.stock_id) : '',
            original_quantity: item.quantity != null ? String(item.quantity) : '0',
        }));

    const { data, setData, post, processing, errors } = useForm({
        invoice_date: toDateInput(invoice.invoice_date) || new Date().toISOString().split('T')[0],
        company_id: invoice.company_id ? String(invoice.company_id) : (defaultCompanyId ? String(defaultCompanyId) : ''),
        customer_id: invoice.customer_id ? String(invoice.customer_id) : '',
        billing_address: invoice.billing_address || '',
        shipping_address: invoice.shipping_address || '',
        place_of_supply: invoice.place_of_supply || '',
        place_of_supply_code: invoice.place_of_supply_code || '',
        payment_terms: invoice.payment_terms || '',
        payment_mode: invoice.payment_mode || 'cash',
        payment_method: invoice.payment_mode || 'cash',
        reference_number: invoice.reference_number || '',
        delivery_details: invoice.delivery_details || '',
        notes: invoice.notes || '',
        round_off: invoice.round_off != null ? String(invoice.round_off) : '',
        discount_percentage: invoice.discount_percentage != null ? String(invoice.discount_percentage) : '',
        selected_company_address: invoice.selected_company_address || '',
        selected_company_address_label: invoice.selected_company_address_label || '',
        product_items: mapInvoiceProductItems(),
    });

    const [addressOptions, setAddressOptions] = useState(companyAddressOptions);
    const [activeCompanyStateCode, setActiveCompanyStateCode] = useState(companyStateCode);

    useEffect(() => {
        if (flash?.success) {
            window.showSuccess?.(flash.success);
        }
        if (flash?.error) {
            window.showError?.(flash.error);
        }
    }, [flash]);

    const applyCompanySelection = useCallback((companyId, resetAddress = true) => {
        const company = billingCompanies.find((c) => String(c.id) === String(companyId));
        const options = (company?.address_options || []).map((opt, index) => ({
            label: opt.label || `Address ${index + 1}`,
            value: opt.value,
            display: `${opt.label || `Address ${index + 1}`}: ${opt.value}`,
        }));
        const fallback = options.length > 0 ? options : companyAddressOptions;
        setAddressOptions(fallback);
        setActiveCompanyStateCode(company?.state_code || (company?.gstin || '').slice(0, 2) || companyStateCode || '');
        if (resetAddress) {
            setData((prev) => ({
                ...prev,
                company_id: companyId ? String(companyId) : '',
                selected_company_address: fallback[0]?.value || prev.selected_company_address || '',
                selected_company_address_label: fallback[0]?.label || prev.selected_company_address_label || '',
            }));
        } else {
            setData('company_id', companyId ? String(companyId) : '');
        }
    }, [billingCompanies, companyAddressOptions, companyStateCode, setData]);

    useEffect(() => {
        if (data.company_id) {
            applyCompanySelection(data.company_id, false);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!data.selected_company_address && addressOptions.length > 0) {
            setData((prev) => ({
                ...prev,
                selected_company_address: addressOptions[0].value,
                selected_company_address_label: addressOptions[0].label,
            }));
        }
    }, [addressOptions, data.selected_company_address, setData]);

    const categoryMap = useMemo(() => {
        const map = new Map();
        (categories || []).forEach((category) => map.set(String(category.id), category));
        return map;
    }, [categories]);

    const itemMap = useMemo(() => {
        const map = new Map();
        (categories || []).forEach((category) => {
            (category.items || []).forEach((item) => {
                map.set(String(item.id), { ...item, category_id: String(category.id) });
            });
        });
        return map;
    }, [categories]);

    const unitMap = useMemo(() => {
        const map = new Map();
        (units || []).forEach((unit) => map.set(String(unit.id), unit));
        return map;
    }, [units]);

    const resolveStockForItemUnit = useCallback((item, unitId) => {
        if (!item) return null;
        const stocks = item.stocks || [];
        if (!unitId) return stocks[0] || null;

        const byId = stocks.find((s) => String(s.unit_id) === String(unitId));
        if (byId) return byId;

        const unit = unitMap.get(String(unitId)) || (item.units || []).find((u) => String(u.id) === String(unitId));
        if (!unit) return null;

        const unitName = (unit.name || '').toLowerCase();
        const unitCode = (unit.code || '').toLowerCase();
        return (
            stocks.find((s) => {
                const stockUnit = String(s.unit || '').toLowerCase();
                return stockUnit === unitName || (unitCode && stockUnit === unitCode);
            }) || null
        );
    }, [unitMap]);

    const getCategoryProducts = (categoryId) => {
        const category = categoryMap.get(String(categoryId));
        return (category?.items || []).filter((item) => item.is_active !== false);
    };

    const selectedCustomer = useMemo(() => {
        if (!data.customer_id) return null;
        return customers.find((c) => String(c.id) === String(data.customer_id)) || null;
    }, [customers, data.customer_id]);

    useEffect(() => {
        if (!selectedCustomer) return;

        const billing = selectedCustomer.address || '';
        const shipping = selectedCustomer.delivery_address || selectedCustomer.address || '';
        const posName = selectedCustomer.state || '';
        const posCode = padStateCode(selectedCustomer.state_code);

        setData((prev) => ({
            ...prev,
            billing_address: billing,
            shipping_address: shipping,
            place_of_supply: posName,
            place_of_supply_code: posCode,
        }));
    }, [selectedCustomer, setData]);

    const selectedCompanyAddress = useMemo(() => {
        if (!data.selected_company_address) return null;
        return addressOptions.find((o) => o.value === data.selected_company_address) || null;
    }, [addressOptions, data.selected_company_address]);

    const companyCode = padStateCode(activeCompanyStateCode);
    const customerCode = padStateCode(data.place_of_supply_code);
    const supplyKnown = companyCode !== '' && customerCode !== '';
    const supplyType = supplyKnown ? (companyCode === customerCode ? 'intra' : 'inter') : 'unknown';

    const enrichRowFromProduct = (row, product, unitId) => {
        const next = { ...row };
        if (!product) {
            next.item_id = '';
            next.stock_id = '';
            next.unit_id = '';
            next.hsn_code = '';
            next.gst_classification = '';
            next.unit_price = '';
            next.available_stock = 0;
            return next;
        }

        const rates = resolveRatesFromProduct(product);
        const allowedUnits = product.units?.length ? product.units : [];
        let resolvedUnitId = unitId || next.unit_id;

        if (!resolvedUnitId && product.primary_unit_id) {
            resolvedUnitId = String(product.primary_unit_id);
        }
        if (!resolvedUnitId && allowedUnits[0]) {
            resolvedUnitId = String(allowedUnits[0].id);
        }

        const stock = resolveStockForItemUnit(product, resolvedUnitId);
        next.item_id = String(product.id);
        next.unit_id = resolvedUnitId ? String(resolvedUnitId) : '';
        next.stock_id = stock ? String(stock.id) : '';
        next.hsn_code = product.hsn_code || '';
        next.gst_classification = rates.classification;
        next.gst_percentage = rates.gstPercentage;
        next.gst_master = product.gst_master || product.gstMaster || null;

        const sellingRate =
            parseFloat(product.selling_rate) ||
            parseFloat(product.selling_price) ||
            parseFloat(product.default_unit_price) ||
            0;

        if (!next.unit_price || parseFloat(next.unit_price) === 0) {
            next.unit_price = sellingRate > 0 ? String(sellingRate) : '';
        }

        if (stock) {
            next.available_stock = parseFloat(stock.quantity_on_hand || 0) || 0;
        } else {
            const allStock = (product.stocks || []).reduce(
                (sum, s) => sum + (parseFloat(s.quantity_on_hand || 0) || 0),
                0
            );
            next.available_stock = allStock;
        }

        return next;
    };

    const recalcRowAmounts = (row, categoryDefaultDiscount) => {
        const next = { ...row };
        const quantity = parseFloat(next.quantity) || 0;
        const unitPrice = parseFloat(next.unit_price) || 0;
        const grossAmount = roundToTwo(quantity * unitPrice);
        const discountPercent =
            parseFloat(next.discount_percentage) > 0
                ? parseFloat(next.discount_percentage)
                : parseFloat(categoryDefaultDiscount || 0);
        const discountAmount = roundToTwo((grossAmount * discountPercent) / 100);
        next.discount_percentage = String(discountPercent);
        next.discount_amount = discountAmount;
        next.line_total = Math.max(0, roundToTwo(grossAmount - discountAmount));
        return next;
    };

    const evaluateStockWarning = (row) => {
        const product = itemMap.get(String(row.item_id));
        const stock = product ? resolveStockForItemUnit(product, row.unit_id) : null;
        const baseAvailable = stock
            ? parseFloat(stock.quantity_on_hand || 0)
            : parseFloat(row.available_stock || 0);
        const originalQty = parseFloat(row.original_quantity || 0);
        const restoredQty =
            row.stock_id && row.original_stock_id && String(row.stock_id) === String(row.original_stock_id)
                ? originalQty
                : 0;
        const availableStock = baseAvailable + restoredQty;
        const requiredQty = parseFloat(row.quantity || 0);
        const insufficient = !!row.stock_id && requiredQty > 0 && requiredQty > availableStock;
        return { insufficient, availableStock };
    };

    const addProductItem = () => {
        setData('product_items', [
            ...data.product_items,
            {
                category_id: '',
                item_id: '',
                stock_id: '',
                unit_id: '',
                quantity: '1',
                unit_price: '',
                discount_percentage: '',
                discount_amount: '',
                hsn_code: '',
                gst_classification: '',
                available_stock: 0,
                stock_warning: false,
                line_total: 0,
            },
        ]);
    };

    const updateProductItem = (index, field, value) => {
        const items = [...data.product_items];
        const wasInsufficient = !!items[index].stock_warning;
        items[index] = { ...items[index], [field]: value };

        const category = categoryMap.get(String(items[index].category_id));
        const categoryDiscount = category?.discount_percentage ?? 0;

        if (field === 'category_id') {
            items[index].item_id = '';
            items[index].stock_id = '';
            items[index].unit_id = '';
            items[index].hsn_code = '';
            items[index].unit_price = '';
            items[index].gst_classification = '';
            items[index].discount_percentage = category ? String(category.discount_percentage ?? 0) : '0';
            items[index].discount_amount = '';
            items[index].available_stock = 0;
            items[index].stock_warning = false;
        }

        if (field === 'item_id') {
            const product = itemMap.get(String(value));
            items[index] = enrichRowFromProduct(items[index], product, null);
            if (product && (!items[index].discount_percentage || parseFloat(items[index].discount_percentage) === 0)) {
                items[index].discount_percentage = String(categoryDiscount ?? 0);
            }
        }

        if (field === 'unit_id') {
            const product = itemMap.get(String(items[index].item_id));
            items[index] = enrichRowFromProduct(items[index], product, value);
        }

        items[index] = recalcRowAmounts(items[index], categoryDiscount);

        const stockState = evaluateStockWarning(items[index]);
        items[index].available_stock = stockState.availableStock;
        items[index].stock_warning = stockState.insufficient;

        if (stockState.insufficient && !wasInsufficient) {
            if (window.showWarning) {
                window.showWarning('This product has insufficient stock');
            } else {
                alert('This product has insufficient stock');
            }
        }

        if (!items[index].stock_id && items[index].item_id && items[index].unit_id) {
            if (window.showWarning) {
                window.showWarning('No stock record for this product and unit.');
            }
        }

        setData('product_items', items);
    };

    const removeProductItem = (index) => {
        setData(
            'product_items',
            data.product_items.filter((_, i) => i !== index)
        );
    };

    const taxPreview = useMemo(() => {
        const rows = data.product_items || [];
        let grossSubtotal = 0;
        let totalDiscount = 0;
        let taxableAmount = 0;
        let exemptedAmount = 0;
        let cgstIntra = 0;
        let sgstIntra = 0;
        let igstInter = 0;

        rows.forEach((row) => {
            if (!row.item_id || !parseFloat(row.quantity)) return;

            const intra = calculateLineTax(row, 'intra');
            const inter = calculateLineTax(row, 'inter');

            grossSubtotal += intra.gross;
            totalDiscount += intra.discountAmount;
            if (isZeroRated(row.gst_classification)) {
                exemptedAmount += intra.exempted;
            } else {
                taxableAmount += intra.taxableTaxable;
            }

            if (supplyType === 'inter') {
                igstInter += inter.igst;
            } else if (supplyType === 'intra') {
                cgstIntra += intra.cgst;
                sgstIntra += intra.sgst;
            } else {
                cgstIntra += intra.cgst;
                sgstIntra += intra.sgst;
                igstInter += inter.igst;
            }
        });

        grossSubtotal = roundToTwo(grossSubtotal);
        totalDiscount = roundToTwo(totalDiscount);
        taxableAmount = roundToTwo(taxableAmount);
        exemptedAmount = roundToTwo(exemptedAmount);
        cgstIntra = roundToTwo(cgstIntra);
        sgstIntra = roundToTwo(sgstIntra);
        igstInter = roundToTwo(igstInter);

        const roundOff = parseFloat(data.round_off) || 0;

        let cgst = 0;
        let sgst = 0;
        let igst = 0;
        let grandIntra = 0;
        let grandInter = 0;

        if (supplyType === 'intra') {
            cgst = cgstIntra;
            sgst = sgstIntra;
            grandIntra = roundToTwo(taxableAmount + exemptedAmount + cgst + sgst + roundOff);
        } else if (supplyType === 'inter') {
            igst = igstInter;
            grandInter = roundToTwo(taxableAmount + exemptedAmount + igst + roundOff);
        } else {
            cgst = cgstIntra;
            sgst = sgstIntra;
            igst = igstInter;
            grandIntra = roundToTwo(taxableAmount + exemptedAmount + cgst + sgst + roundOff);
            grandInter = roundToTwo(taxableAmount + exemptedAmount + igst + roundOff);
        }

        const totalGst =
            supplyType === 'inter'
                ? roundToTwo(igst)
                : roundToTwo(cgst + sgst);
        const grandTotal =
            supplyType === 'inter'
                ? grandInter
                : supplyType === 'intra'
                  ? grandIntra
                  : grandIntra;

        const advancePayment = 0;
        const dueAmount = Math.max(0, roundToTwo(grandTotal - advancePayment));

        return {
            grossSubtotal,
            totalDiscount,
            taxableAmount,
            exemptedAmount,
            cgst,
            sgst,
            igst,
            totalGst,
            grandTotal,
            grandIntra,
            grandInter,
            dueAmount,
            supplyType,
        };
    }, [data.product_items, data.round_off, data.discount_percentage, supplyType]);

    const handlePaymentModeChange = (value) => {
        setData((prev) => ({ ...prev, payment_mode: value, payment_method: value }));
    };

    const productItemError = (index, field) => errors[`product_items.${index}.${field}`];

    const handleSubmit = (e) => {
        e.preventDefault();

        post(route('billing.update', invoice.id), {
            transform: (form) => ({
                ...form,
                _method: 'put',
                product_items: (form.product_items || []).map((row) => ({
                    category_id: row.category_id,
                    item_id: row.item_id,
                    stock_id: row.stock_id,
                    unit_id: row.unit_id,
                    quantity: row.quantity,
                    unit_price: row.unit_price,
                    discount_percentage: row.discount_percentage,
                    discount_amount: row.discount_amount,
                    hsn_code: row.hsn_code,
                    gst_classification: row.gst_classification,
                })),
            }),
        });
    };

    const classificationLabel = (value) => {
        const v = normalizeClassification(value);
        return v.replace(/_/g, ' ');
    };

    return (
        <SidebarLayout>
            <Head title={`Edit Invoice ${invoice.invoice_number}`} />

            <div className="p-6">
                <div className="flex items-center mb-6">
                    <Link
                        href={route('billing.index')}
                        className="mr-4 text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                        <ArrowLeftIcon className="w-6 h-6" />
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Edit Invoice</h1>
                        <p className="text-gray-600 dark:text-gray-400 mt-1">{invoice.invoice_number}</p>
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-white mb-4">Customer &amp; Invoice</h2>
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Invoice Date</label>
                                <input
                                    type="date"
                                    value={data.invoice_date}
                                    onChange={(e) => setData('invoice_date', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                    required
                                />
                                {errors.invoice_date && <div className="text-red-600 text-sm mt-1">{errors.invoice_date}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Billing Company</label>
                                <select
                                    value={data.company_id}
                                    onChange={(e) => applyCompanySelection(e.target.value, true)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                    required
                                >
                                    <option value="">Select billing company</option>
                                    {billingCompanies.map((company) => (
                                        <option key={company.id} value={company.id}>
                                            {company.name}{company.is_default ? ' (Default)' : ''}{company.is_active === false ? ' (Inactive)' : ''}
                                        </option>
                                    ))}
                                </select>
                                {errors.company_id && <div className="text-red-600 text-sm mt-1">{errors.company_id}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Customer</label>
                                <select
                                    value={data.customer_id}
                                    onChange={(e) => setData('customer_id', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md bg-gray-50"
                                    disabled
                                >
                                    <option value="">Select customer</option>
                                    {customers.map((customer) => (
                                        <option key={customer.id} value={customer.id}>
                                            {customer.name} ({customer.mobile_number})
                                        </option>
                                    ))}
                                </select>
                                {errors.customer_id && <div className="text-red-600 text-sm mt-1">{errors.customer_id}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Company Billing Address</label>
                                <select
                                    value={data.selected_company_address}
                                    onChange={(e) => {
                                        const selected = addressOptions.find((option) => option.value === e.target.value);
                                        setData((prev) => ({
                                            ...prev,
                                            selected_company_address: e.target.value,
                                            selected_company_address_label: selected?.label || '',
                                        }));
                                    }}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                    required
                                >
                                    <option value="">Select company address</option>
                                    {addressOptions.map((option, index) => (
                                        <option key={`${option.label}-${index}`} value={option.value}>
                                            {option.display || `${option.label}: ${option.value}`}
                                        </option>
                                    ))}
                                </select>
                                {errors.selected_company_address && (
                                    <div className="text-red-600 text-sm mt-1">{errors.selected_company_address}</div>
                                )}
                                {selectedCompanyAddress && (
                                    <textarea
                                        value={selectedCompanyAddress.value}
                                        readOnly
                                        rows={2}
                                        className="mt-2 w-full border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 rounded-md text-sm"
                                    />
                                )}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Billing Address</label>
                                <textarea
                                    value={data.billing_address}
                                    onChange={(e) => setData('billing_address', e.target.value)}
                                    rows={3}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.billing_address && <div className="text-red-600 text-sm mt-1">{errors.billing_address}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Shipping Address</label>
                                <textarea
                                    value={data.shipping_address}
                                    onChange={(e) => setData('shipping_address', e.target.value)}
                                    rows={3}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.shipping_address && <div className="text-red-600 text-sm mt-1">{errors.shipping_address}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Place of Supply</label>
                                <input
                                    type="text"
                                    value={data.place_of_supply}
                                    readOnly
                                    className="w-full border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 rounded-md mb-2"
                                    placeholder="Select customer"
                                />
                                <input
                                    type="text"
                                    value={data.place_of_supply_code}
                                    readOnly
                                    className="w-full border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                    placeholder="State code"
                                />
                                {errors.place_of_supply_code && (
                                    <div className="text-red-600 text-sm mt-1">{errors.place_of_supply_code}</div>
                                )}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Payment Terms</label>
                                <input
                                    type="text"
                                    value={data.payment_terms}
                                    onChange={(e) => setData('payment_terms', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.payment_terms && <div className="text-red-600 text-sm mt-1">{errors.payment_terms}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Payment Mode</label>
                                <select
                                    value={data.payment_mode}
                                    onChange={(e) => handlePaymentModeChange(e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                >
                                    <option value="cash">Cash</option>
                                    <option value="card">Card</option>
                                    <option value="upi">UPI</option>
                                    <option value="bank_transfer">Bank Transfer</option>
                                    <option value="cheque">Cheque</option>
                                    <option value="other">Other</option>
                                </select>
                                {errors.payment_mode && <div className="text-red-600 text-sm mt-1">{errors.payment_mode}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reference Number</label>
                                <input
                                    type="text"
                                    value={data.reference_number}
                                    onChange={(e) => setData('reference_number', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.reference_number && <div className="text-red-600 text-sm mt-1">{errors.reference_number}</div>}
                            </div>
                            <div className="md:col-span-2 lg:col-span-3">
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Delivery Details</label>
                                <textarea
                                    value={data.delivery_details}
                                    onChange={(e) => setData('delivery_details', e.target.value)}
                                    rows={2}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.delivery_details && <div className="text-red-600 text-sm mt-1">{errors.delivery_details}</div>}
                            </div>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-white mb-4">Product Items</h2>

                        {errors.product_items && typeof errors.product_items === 'string' && (
                            <div className="text-red-600 text-sm mb-3">{errors.product_items}</div>
                        )}

                        {data.product_items.length === 0 ? (
                            <p className="text-sm text-gray-500">No products added.</p>
                        ) : (
                            <div className="overflow-x-auto -mx-2">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="text-left text-xs uppercase text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                            <th className="px-2 py-2">Category</th>
                                            <th className="px-2 py-2">Product</th>
                                            <th className="px-2 py-2">Unit</th>
                                            <th className="px-2 py-2">HSN</th>
                                            <th className="px-2 py-2">GST Class</th>
                                            <th className="px-2 py-2">Qty</th>
                                            <th className="px-2 py-2">Rate</th>
                                            <th className="px-2 py-2">Disc %</th>
                                            <th className="px-2 py-2">Line</th>
                                            <th className="px-2 py-2" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                        {data.product_items.map((item, index) => {
                                            const products = getCategoryProducts(item.category_id);
                                            const product = itemMap.get(String(item.item_id));
                                            const allowedUnits =
                                                product?.units?.length > 0
                                                    ? product.units
                                                    : item.unit_id
                                                      ? [unitMap.get(String(item.unit_id))].filter(Boolean)
                                                      : [];

                                            return (
                                                <tr key={index} className="align-top">
                                                    <td className="px-2 py-2 min-w-[10rem]">
                                                        <select
                                                            value={item.category_id}
                                                            onChange={(e) => updateProductItem(index, 'category_id', e.target.value)}
                                                            className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        >
                                                            <option value="">Category</option>
                                                            {(categories || []).map((category) => (
                                                                <option key={category.id} value={category.id}>
                                                                    {category.name}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        {productItemError(index, 'category_id') && (
                                                            <p className="text-red-600 text-xs mt-1">{productItemError(index, 'category_id')}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2 min-w-[12rem]">
                                                        <select
                                                            value={item.item_id}
                                                            onChange={(e) => updateProductItem(index, 'item_id', e.target.value)}
                                                            disabled={!item.category_id}
                                                            className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        >
                                                            <option value="">Product</option>
                                                            {products.map((p) => (
                                                                <option key={p.id} value={p.id}>
                                                                    {p.name}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        {productItemError(index, 'stock_id') && (
                                                            <p className="text-red-600 text-xs mt-1">{productItemError(index, 'stock_id')}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2 min-w-[8rem]">
                                                        <select
                                                            value={item.unit_id}
                                                            onChange={(e) => updateProductItem(index, 'unit_id', e.target.value)}
                                                            disabled={!item.item_id}
                                                            className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        >
                                                            <option value="">Unit</option>
                                                            {allowedUnits.map((u) => (
                                                                <option key={u.id} value={u.id}>
                                                                    {u.name}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        {item.stock_id && (
                                                            <p className="text-xs text-gray-500 mt-1">
                                                                Avail: {parseFloat(item.available_stock || 0).toLocaleString('en-IN')}
                                                            </p>
                                                        )}
                                                        {item.stock_warning && (
                                                            <p className="text-xs text-red-600 dark:text-red-400 mt-1">Low stock</p>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <input
                                                            type="text"
                                                            value={item.hsn_code || ''}
                                                            readOnly
                                                            className="w-24 border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 rounded-md text-xs"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2 min-w-[7rem]">
                                                        <input
                                                            type="text"
                                                            value={classificationLabel(item.gst_classification)}
                                                            readOnly
                                                            title="Tax class from product master"
                                                            className="w-full border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 dark:text-gray-300 rounded-md text-xs capitalize"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <input
                                                            type="number"
                                                            min="0.01"
                                                            step="0.01"
                                                            value={item.quantity}
                                                            onChange={(e) => updateProductItem(index, 'quantity', e.target.value)}
                                                            className="w-20 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        />
                                                        {productItemError(index, 'quantity') && (
                                                            <p className="text-red-600 text-xs mt-1">{productItemError(index, 'quantity')}</p>
                                                        )}
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <input
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            value={item.unit_price}
                                                            onChange={(e) => updateProductItem(index, 'unit_price', e.target.value)}
                                                            className="w-24 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <input
                                                            type="number"
                                                            min="0"
                                                            max="100"
                                                            step="0.01"
                                                            value={item.discount_percentage}
                                                            onChange={(e) => updateProductItem(index, 'discount_percentage', e.target.value)}
                                                            className="w-20 border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                                        />
                                                    </td>
                                                    <td className="px-2 py-2 whitespace-nowrap text-gray-900 dark:text-gray-100">
                                                        {formatCurrency(item.line_total)}
                                                    </td>
                                                    <td className="px-2 py-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => removeProductItem(index)}
                                                            className="p-1 text-red-600 hover:text-red-700"
                                                        >
                                                            <TrashIcon className="w-5 h-5" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <div className="mt-4 flex justify-end">
                            <button
                                type="button"
                                onClick={addProductItem}
                                className="inline-flex items-center px-3 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg transition-colors duration-200"
                            >
                                <PlusIcon className="w-4 h-4 mr-2" />
                                Add Product
                            </button>
                        </div>
                    </div>

                    <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-white mb-4">Summary (preview)</h2>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Round Off</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    value={data.round_off}
                                    onChange={(e) => setData('round_off', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                    placeholder="0.00"
                                />
                                {errors.round_off && <div className="text-red-600 text-sm mt-1">{errors.round_off}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notes</label>
                                <textarea
                                    rows={2}
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                                {errors.notes && <div className="text-red-600 text-sm mt-1">{errors.notes}</div>}
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Invoice discount %</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value={data.discount_percentage}
                                    onChange={(e) => setData('discount_percentage', e.target.value)}
                                    className="w-full border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 rounded-md"
                                />
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount paid</label>
                                <input
                                    type="text"
                                    readOnly
                                    value={parseFloat(invoice.amount_paid || 0).toLocaleString('en-IN', { minimumFractionDigits: 2 })}
                                    className="w-full border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 rounded-md"
                                />
                            </div>
                        </div>

                        {taxPreview.supplyType === 'unknown' && (
                            <p className="text-xs text-amber-700 dark:text-amber-300 mb-3">
                                Place of supply or company state is incomplete — CGST/SGST (intra) and IGST (inter) below are estimates;
                                only one will apply on the final invoice.
                            </p>
                        )}

                        <div className="space-y-2 text-sm text-gray-700 dark:text-gray-300 border-t border-gray-200 dark:border-gray-700 pt-4">
                            <div className="flex justify-between">
                                <span>Gross</span>
                                <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.grossSubtotal)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>Discount</span>
                                <span className="font-medium text-gray-900 dark:text-white">
                                    -{formatCurrency(taxPreview.totalDiscount)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span>Taxable</span>
                                <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.taxableAmount)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span>Exempted</span>
                                <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.exemptedAmount)}</span>
                            </div>
                            {(taxPreview.supplyType === 'intra' || taxPreview.supplyType === 'unknown') && (
                                <>
                                    <div className="flex justify-between">
                                        <span>CGST{taxPreview.supplyType === 'unknown' ? ' (est.)' : ''}</span>
                                        <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.cgst)}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span>SGST{taxPreview.supplyType === 'unknown' ? ' (est.)' : ''}</span>
                                        <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.sgst)}</span>
                                    </div>
                                </>
                            )}
                            {(taxPreview.supplyType === 'inter' || taxPreview.supplyType === 'unknown') && (
                                <div className="flex justify-between">
                                    <span>IGST{taxPreview.supplyType === 'unknown' ? ' (est.)' : ''}</span>
                                    <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.igst)}</span>
                                </div>
                            )}
                            <div className="flex justify-between">
                                <span>Total GST</span>
                                <span className="font-medium text-gray-900 dark:text-white">{formatCurrency(taxPreview.totalGst)}</span>
                            </div>
                            <div className="flex justify-between text-base font-semibold border-t border-gray-200 dark:border-gray-700 pt-2">
                                <span>Grand Total</span>
                                <span className="text-gray-900 dark:text-white">{formatCurrency(taxPreview.grandTotal)}</span>
                            </div>
                            {taxPreview.supplyType === 'unknown' && (
                                <div className="flex justify-between text-sm text-gray-500">
                                    <span>Grand Total (inter est.)</span>
                                    <span>{formatCurrency(taxPreview.grandInter)}</span>
                                </div>
                            )}
                            {parseFloat(invoice.amount_paid || 0) > 0 && (
                                <div className="flex justify-between font-semibold text-orange-600 dark:text-orange-400">
                                    <span>Est. due after save</span>
                                    <span>{formatCurrency(Math.max(0, taxPreview.grandTotal - parseFloat(invoice.amount_paid || 0)))}</span>
                                </div>
                            )}
                            {errors.error && <div className="text-red-600 text-sm">{errors.error}</div>}
                            {errors.stock && <div className="text-red-600 text-sm">{errors.stock}</div>}
                            {errors.gst && <div className="text-red-600 text-sm">{errors.gst}</div>}
                        </div>
                    </div>

                    <div className="flex items-center justify-end space-x-3">
                        <Link
                            href={route('billing.index')}
                            className="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-lg transition-colors duration-200"
                        >
                            Cancel
                        </Link>
                        <button
                            type="submit"
                            disabled={processing}
                            className="bg-primary-600 hover:bg-primary-700 text-white px-4 py-2 rounded-lg transition-colors duration-200 disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {processing ? 'Saving...' : 'Update Invoice'}
                        </button>
                    </div>
                </form>
            </div>
        </SidebarLayout>
    );
}