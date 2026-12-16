    import { useState, useEffect, useMemo } from 'react';
    import { Head, useForm, router } from '@inertiajs/react';
    import SidebarLayout from '../../Layouts/SidebarLayout';
    import { ArrowLeftIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
    import { route } from '@/utils/route';
    import {
        normalizeStateCode,
        resolveSupplyType,
        isZeroRatedClassification,
        normalizeClassification,
    } from '@/utils/indianStates';

    const round2 = (n) => Math.round((parseFloat(n) || 0) * 100) / 100;

    const resolveItemRates = (item) => {
        const master = item?.gst_master || item?.gstMaster || null;
        const classification = normalizeClassification(master?.classification || item?.gst_classification || 'taxable');
        let cgst = parseFloat(master?.cgst_percentage ?? 0) || 0;
        let sgst = parseFloat(master?.sgst_percentage ?? 0) || 0;
        let igst = parseFloat(master?.igst_percentage ?? 0) || 0;
        let gstPercentage = master
            ? (igst > 0 ? igst : parseFloat(master.gst_percentage ?? 0) || 0)
            : parseFloat(item?.gst_percentage ?? 0) || 0;
        if (isZeroRatedClassification(classification)) {
            gstPercentage = 0;
            cgst = 0;
            sgst = 0;
            igst = 0;
        } else if (gstPercentage <= 0) {
            gstPercentage = igst > 0 ? igst : cgst + sgst;
        }
        if (gstPercentage > 0 && cgst <= 0 && sgst <= 0) {
            cgst = round2(gstPercentage / 2);
            sgst = round2(gstPercentage - cgst);
            igst = gstPercentage;
        }
        return { classification, gstPercentage, cgst, sgst, igst, master };
    };

    const calcLineFromItem = (row, supplyType) => {
        const qty = parseFloat(row.quantity) || 0;
        const price = parseFloat(row.unit_price) || 0;
        const gross = round2(qty * price);
        const discPct = parseFloat(row.discount_percentage) || 0;
        const discount = round2((gross * discPct) / 100);
        const taxable = round2(Math.max(0, gross - discount));
        const rates = resolveItemRates(row);
        let cgst = 0;
        let sgst = 0;
        let igst = 0;
        let lineGstPct = rates.gstPercentage;

        if (!isZeroRatedClassification(rates.classification) && taxable > 0) {
            if (supplyType === 'intra') {
                let cRate = rates.cgst;
                let sRate = rates.sgst;
                if (cRate <= 0 && sRate <= 0 && rates.gstPercentage > 0) {
                    cRate = round2(rates.gstPercentage / 2);
                    sRate = round2(rates.gstPercentage - cRate);
                }
                cgst = round2((taxable * cRate) / 100);
                sgst = round2((taxable * sRate) / 100);
                lineGstPct = round2(cRate + sRate);
            } else if (supplyType === 'inter') {
                const iRate = rates.igst > 0 ? rates.igst : rates.gstPercentage;
                igst = round2((taxable * iRate) / 100);
                lineGstPct = iRate;
            }
        } else {
            lineGstPct = 0;
        }

        const totalGst = round2(cgst + sgst + igst);
        return {
            ...row,
            gst_classification: rates.classification,
            gst_percentage: lineGstPct,
            gst_master_id: rates.master?.id || row.gst_master_id || null,
            taxable_amount: taxable,
            cgst_amount: cgst,
            sgst_amount: sgst,
            igst_amount: igst,
            total_gst: totalGst,
            net_rate: qty > 0 ? round2(taxable / qty) : 0,
            amount: round2(taxable + totalGst),
        };
    };

    export default function Create({ auth, vendors, items: allItems, flash, companyStateCode = '', companyState = '' }) {
        const getItemLabel = (item) => `${item.item_code} - ${item.name}`;
        const getItemSearchText = (item) => `${item.item_code} ${item.name} ${item.default_unit_price ?? ''} ${item.unit_price ?? ''}`.toLowerCase();
        const formatCurrency = (value) => `Rs. ${parseFloat(value || 0).toFixed(2)}`;
        const [liveItems, setLiveItems] = useState(allItems || []);

        const getFilteredItemsForRow = (row) => {
            let filteredItems = liveItems.filter((itm) => !row.category_id || String(itm.category_id) === String(row.category_id));
            const searchTerm = (row.item_search || '').trim().toLowerCase();

            if (searchTerm !== '') {
                filteredItems = filteredItems.filter((itm) => getItemSearchText(itm).includes(searchTerm));
            }

            return filteredItems;
        };

        const categoryOptions = useMemo(() => {
            const categoryMap = new Map();
            liveItems.forEach((item) => {
                if (item.category_id && item.category?.name) {
                    categoryMap.set(String(item.category_id), {
                        id: String(item.category_id),
                        name: item.category.name,
                    });
                }
            });

            return Array.from(categoryMap.values()).sort((a, b) => a.name.localeCompare(b.name));
        }, [liveItems]);

        const { data, setData, post, processing, errors } = useForm({
            po_date: new Date().toISOString().split('T')[0],
            inv_cha_no: '',
            supplier_invoice_number: '',
            supplier_invoice_date: '',
            vendor_id: '',
            vendor_address: '',
            vendor_gstin: '',
            vendor_state: '',
            vendor_state_code: '',
            deliver_address: '',
            expected_delivery: '',
            attachments: [],
            items: [
                {
                    category_id: '',
                    item_id: '',
                    item_search: '',
                    item_picker_open: true,
                    hsn_code: '',
                    quantity: '0',
                    unit_id: '',
                    unit_price: '0',
                    discount_percentage: '0',
                    net_rate: 0,
                    amount: 0,
                    gst_percentage: 0
                }
            ],
            subtotal: '0',
            delivery_charges: '0',
            gst_type: 'intra',
            cgst_percentage: '9',
            sgst_percentage: '9',
            igst_percentage: '0',
            tcs_percentage: '0',
            round_off: '0',
            gross_amount: '0',
            discount: '0',
            total: '0',
            net_amount: '0',
            terms: '',
            notes: '',
            reference: ''
        });

        const [selectedVendor, setSelectedVendor] = useState(null);
        const [fileList, setFileList] = useState([]);

        // Create item map for easy lookup
        const itemMap = useMemo(() => {
            const map = new Map();
            liveItems.forEach(item => map.set(String(item.id), item));
            return map;
        }, [liveItems]);

        useEffect(() => {
            setLiveItems(allItems || []);
        }, [allItems]);

        const currentSupplyType = () => {
            const supply = resolveSupplyType(companyStateCode, data.vendor_state_code, companyState, data.vendor_state);
            return supply.supplyType === 'unknown' ? (data.gst_type || 'intra') : supply.supplyType;
        };

        const recalculateRow = (row) => calcLineFromItem(row, currentSupplyType());

        const refreshItems = async () => {
            try {
                const response = await fetch(`${route('items.active')}?t=${Date.now()}`, {
                    headers: {
                        Accept: 'application/json',
                        'Cache-Control': 'no-cache',
                    },
                });

                if (!response.ok) {
                    return;
                }

                const latestItems = await response.json();
                if (!Array.isArray(latestItems)) {
                    return;
                }

                setLiveItems(latestItems);

                setData((prev) => {
                    const latestMap = new Map();
                    latestItems.forEach((itm) => latestMap.set(String(itm.id), itm));

                    let changed = false;
                    const syncedItems = prev.items.map((row) => {
                        if (!row.item_id) {
                            return row;
                        }

                        const latest = latestMap.get(String(row.item_id));
                        if (!latest) {
                            return row;
                        }

                        const nextRow = { ...row };
                        const latestCategoryId = latest.category_id ? String(latest.category_id) : '';
                        const latestSearch = getItemLabel(latest);
                        const latestHsn = latest.hsn_code || '';
                        const latestGst = parseFloat(latest.gst_percentage || 0);
                        const latestUnitPrice = String(latest.default_unit_price ?? latest.unit_price ?? 0);

                        if (nextRow.category_id !== latestCategoryId) {
                            nextRow.category_id = latestCategoryId;
                            changed = true;
                        }
                        if ((nextRow.item_search || '') !== latestSearch) {
                            nextRow.item_search = latestSearch;
                            changed = true;
                        }
                        if ((nextRow.hsn_code || '') !== latestHsn) {
                            nextRow.hsn_code = latestHsn;
                            changed = true;
                        }
                        if (parseFloat(nextRow.gst_percentage || 0) !== latestGst) {
                            nextRow.gst_percentage = latestGst;
                            changed = true;
                        }
                        if (String(nextRow.unit_price ?? '') !== latestUnitPrice) {
                            nextRow.unit_price = latestUnitPrice;
                            changed = true;
                        }

                        const recalculatedRow = recalculateRow(nextRow);
                        if (
                            recalculatedRow.net_rate !== nextRow.net_rate ||
                            recalculatedRow.amount !== nextRow.amount
                        ) {
                            changed = true;
                        }

                        return recalculatedRow;
                    });

                    if (!changed) {
                        return prev;
                    }

                    return {
                        ...prev,
                        items: syncedItems,
                    };
                });
            } catch {
                // Skip toast noise for background refresh.
            }
        };

        useEffect(() => {
            void refreshItems();

            const handleFocus = () => {
                void refreshItems();
            };

            const intervalId = window.setInterval(() => {
                void refreshItems();
            }, 30000);

            window.addEventListener('focus', handleFocus);
            return () => {
                window.removeEventListener('focus', handleFocus);
                window.clearInterval(intervalId);
            };
        }, []);

        // Show flash messages
        useEffect(() => {
            if (flash?.success) {
                window.showSuccess?.(flash.success);
            }
            if (flash?.error) {
                window.showError?.(flash.error);
            }
        }, [flash]);

        // Handle vendor selection
        const handleVendorChange = (vendorId) => {
            const vendor = vendors.find(v => v.id === parseInt(vendorId));
            setSelectedVendor(vendor);
            const supply = resolveSupplyType(companyStateCode, vendor?.state_code, companyState, vendor?.state);
            setData(prevData => ({
                ...prevData,
                vendor_id: vendorId,
                vendor_address: vendor ? vendor.address || '' : '',
                vendor_gstin: vendor?.gst_number || '',
                vendor_state: vendor?.state || '',
                vendor_state_code: normalizeStateCode(vendor?.state_code, vendor?.state) || vendor?.state_code || '',
                gst_type: supply.supplyType === 'unknown' ? prevData.gst_type : supply.supplyType,
            }));
        };

        // Handle file upload
        const handleFileChange = (e) => {
            const files = Array.from(e.target.files);
            setFileList(files);
            setData('attachments', files);
        };

        // Add new item row
        const addItem = () => {
            setData('items', [
                ...data.items,
                {
                    category_id: '',
                    item_id: '',
                    item_search: '',
                    item_picker_open: true,
                    hsn_code: '',
                    quantity: '0',
                    unit_id: '',
                    unit_price: '0',
                    discount_percentage: '0',
                    net_rate: 0,
                    amount: 0,
                    gst_percentage: 0
                }
            ]);
        };

        // Remove item row
        const removeItem = (index) => {
            if (data.items.length > 1) {
                const newItems = data.items.filter((_, i) => i !== index);
                setData('items', newItems);
            }
        };

        // Update item field
        const updateItem = (index, field, value) => {
            const newItems = [...data.items];
            newItems[index][field] = value;

            // When item is selected, populate unit and gst from GST Master
            if (field === 'item_id') {
                const item = itemMap.get(value);
                if (item) {
                    const rates = resolveItemRates(item);
                    newItems[index].category_id = item.category_id ? String(item.category_id) : '';
                    newItems[index].item_search = getItemLabel(item);
                    newItems[index].item_picker_open = false;
                    newItems[index].hsn_code = item.hsn_code || '';
                    newItems[index].gst_percentage = rates.gstPercentage;
                    newItems[index].gst_classification = rates.classification;
                    newItems[index].gst_master_id = item.gst_master_id || rates.master?.id || null;
                    newItems[index].gst_master = rates.master;
                    newItems[index].unit_id = item.primary_unit_id ? String(item.primary_unit_id) : '';
                    newItems[index].unit_price = String(item.default_unit_price || 0);
                } else {
                    newItems[index].item_search = '';
                    newItems[index].item_picker_open = true;
                    newItems[index].hsn_code = '';
                    newItems[index].gst_percentage = 0;
                    newItems[index].gst_classification = '';
                    newItems[index].gst_master_id = null;
                    newItems[index].gst_master = null;
                    newItems[index].unit_price = '0';
                }
            }

            if (field === 'category_id') {
                newItems[index].item_id = '';
                newItems[index].item_search = '';
                newItems[index].item_picker_open = true;
                newItems[index].hsn_code = '';
                newItems[index].gst_percentage = 0;
                newItems[index].unit_price = '0';
            }

            // Recalculate amounts
            newItems[index] = recalculateRow(newItems[index]);

            setData('items', newItems);
        };

        const handleGstTypeChange = (value) => {
            // Supply type is auto-derived; keep handler for compatibility but prefer auto value.
            setData((prevData) => ({
                ...prevData,
                gst_type: value,
            }));
        };

        const validateGstSelection = () => {
            const supply = resolveSupplyType(companyStateCode, data.vendor_state_code, companyState, data.vendor_state);
            if (supply.supplyType === 'unknown' && data.vendor_id) {
                window.showError?.('Vendor or company state code is missing. Set numeric GST state codes (e.g. 19 for West Bengal).');
                return false;
            }

            const incomplete = data.items.find((item) => {
                if (!item.item_id || !(parseFloat(item.quantity) > 0)) return false;
                const rates = resolveItemRates(item);
                if (isZeroRatedClassification(rates.classification)) return false;
                return rates.gstPercentage <= 0 && rates.cgst <= 0 && rates.sgst <= 0 && rates.igst <= 0;
            });
            if (incomplete) {
                window.showError?.(
                    'Product GST Master is incomplete (0% taxable). Assign GST 5%/12%/18%/28% (or Nil/Exempt/Non-GST) in Product Master / GST Master.'
                );
                return false;
            }

            const cgstPct = parseFloat(data.cgst_percentage) || 0;
            const sgstPct = parseFloat(data.sgst_percentage) || 0;
            const igstPct = parseFloat(data.igst_percentage) || 0;

            const hasCgst = cgstPct > 0;
            const hasSgst = sgstPct > 0;
            const hasIgst = igstPct > 0;

            if (!hasCgst && !hasSgst && !hasIgst) {
                return true;
            }

            if ((hasCgst && !hasSgst) || (!hasCgst && hasSgst)) {
                window.showError?.('Both CGST and SGST are required.');
                return false;
            }

            if (hasIgst && (hasCgst || hasSgst)) {
                window.showError?.('You cannot enter IGST with CGST & SGST.');
                return false;
            }

            return true;
        };

        const validateHsnCodes = () => {
            const hasMissingHsn = data.items.some((item) => item.item_id && !(item.hsn_code || '').trim());
            if (hasMissingHsn) {
                window.showError?.('HSN Code is required for this product.');
                return false;
            }
            return true;
        };

        // Aggregate totals from line-level GST (already computed in recalculateRow).
        useEffect(() => {
            const supply = resolveSupplyType(
                companyStateCode,
                data.vendor_state_code,
                companyState,
                data.vendor_state
            );
            const supplyType = supply.supplyType === 'unknown' ? (data.gst_type || 'intra') : supply.supplyType;
            const pricedItems = data.items.map((row) => calcLineFromItem(row, supplyType));

            const taxableSum = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.taxable_amount) || 0), 0));
            const cgstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.cgst_amount) || 0), 0));
            const sgstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.sgst_amount) || 0), 0));
            const igstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.igst_amount) || 0), 0));
            const gstAmount = round2(cgstAmount + sgstAmount + igstAmount);
            const deliveryCharges = parseFloat(data.delivery_charges) || 0;
            const tcsPct = parseFloat(data.tcs_percentage) || 0;
            const roundOff = parseFloat(data.round_off) || 0;
            const discount = parseFloat(data.discount) || 0;
            const baseAmount = round2(taxableSum + deliveryCharges);
            const tcsAmount = round2(((baseAmount + gstAmount) * tcsPct) / 100);
            const netAmount = round2(baseAmount + gstAmount + tcsAmount + roundOff - discount);
            const cgstPct = taxableSum > 0 && supplyType === 'intra' ? round2((cgstAmount / taxableSum) * 100) : 0;
            const sgstPct = taxableSum > 0 && supplyType === 'intra' ? round2((sgstAmount / taxableSum) * 100) : 0;
            const igstPct = taxableSum > 0 && supplyType === 'inter' ? round2((igstAmount / taxableSum) * 100) : 0;

            setData((prev) => {
                const next = {
                    ...prev,
                    gst_type: supplyType,
                    cgst_percentage: String(cgstPct),
                    sgst_percentage: String(sgstPct),
                    igst_percentage: String(igstPct),
                    subtotal: taxableSum.toFixed(2),
                    gross_amount: baseAmount.toFixed(2),
                    cgst_amount: cgstAmount.toFixed(2),
                    sgst_amount: sgstAmount.toFixed(2),
                    igst_amount: igstAmount.toFixed(2),
                    tcs_amount: tcsAmount.toFixed(2),
                    tax: gstAmount.toFixed(2),
                    total: netAmount.toFixed(2),
                    net_amount: netAmount.toFixed(2),
                };
                // Refresh line tax fields when supply type or rates change.
                const needsLineSync = prev.items.some((row, idx) =>
                    String(row.amount) !== String(pricedItems[idx]?.amount)
                    || String(row.total_gst || 0) !== String(pricedItems[idx]?.total_gst || 0)
                    || String(row.gst_percentage || 0) !== String(pricedItems[idx]?.gst_percentage || 0)
                );
                if (needsLineSync) {
                    next.items = pricedItems;
                }
                return next;
            });
            // eslint-disable-next-line react-hooks/exhaustive-deps
        }, [
            data.items,
            data.delivery_charges,
            data.vendor_state_code,
            data.vendor_state,
            data.tcs_percentage,
            data.round_off,
            data.discount,
            companyStateCode,
            companyState,
        ]);

        const handleSubmit = (e) => {
            e.preventDefault();
            
            // Validate items
            const hasValidItems = data.items.some(item => item.item_id && parseFloat(item.quantity) > 0);
            if (!hasValidItems) {
                window.showError?.('Please add at least one item');
                return;
            }

            if (!validateGstSelection()) {
                return;
            }

            if (!validateHsnCodes()) {
                return;
            }

            // Prepare submission data
            const submitData = {
                po_date: data.po_date,
                inv_cha_no: data.inv_cha_no || '',
                supplier_invoice_number: data.supplier_invoice_number || '',
                supplier_invoice_date: data.supplier_invoice_date || '',
                vendor_id: data.vendor_id,
                vendor_address: data.vendor_address,
                vendor_gstin: data.vendor_gstin || '',
                vendor_state: data.vendor_state || '',
                vendor_state_code: data.vendor_state_code || '',
                deliver_address: data.deliver_address,
                expected_delivery: data.expected_delivery || '',
                items: data.items.map(item => ({
                    item_id: item.item_id,
                    unit_id: item.unit_id || null,
                    hsn_code: (item.hsn_code || '').trim(),
                    quantity: parseFloat(item.quantity) || 0,
                    unit_price: parseFloat(item.unit_price) || 0,
                    discount_percentage: parseFloat(item.discount_percentage) || 0,
                    gst_percentage: parseFloat(item.gst_percentage) || 0
                })),
                subtotal: parseFloat(data.subtotal) || 0,
                delivery_charges: parseFloat(data.delivery_charges) || 0,
                gst_type: data.gst_type || 'intra',
                cgst_percentage: parseFloat(data.cgst_percentage) || 0,
                sgst_percentage: parseFloat(data.sgst_percentage) || 0,
                igst_percentage: parseFloat(data.igst_percentage) || 0,
                tcs_percentage: parseFloat(data.tcs_percentage) || 0,
                round_off: parseFloat(data.round_off) || 0,
                gross_amount: parseFloat(data.gross_amount) || 0,
                discount: parseFloat(data.discount) || 0,
                total: parseFloat(data.total) || 0,
                net_amount: parseFloat(data.net_amount) || 0,
                cgst_amount: parseFloat(data.cgst_amount) || 0,
                sgst_amount: parseFloat(data.sgst_amount) || 0,
                igst_amount: parseFloat(data.igst_amount) || 0,
                tcs_amount: parseFloat(data.tcs_amount) || 0,
                terms: data.terms || '',
                notes: data.notes || '',
                reference: data.reference || ''
            };

            if (data.attachments && data.attachments.length > 0) {
                const formData = new FormData();
                Object.keys(submitData).forEach(key => {
                    if (key === 'items') {
                        formData.append(key, JSON.stringify(submitData[key]));
                    } else {
                        formData.append(key, submitData[key]);
                    }
                });
                data.attachments.forEach((file, index) => {
                    formData.append(`attachments[${index}]`, file);
                });

                post(route('purchase-bills.store'), {
                    data: formData,
                    forceFormData: true,
                    preserveScroll: false,
                    onError: (errors) => {
                        Object.keys(errors).forEach(key => {
                            window.showError?.(errors[key]);
                        });
                    }
                });
            } else {
                submitData.items = JSON.stringify(submitData.items);
                post(route('purchase-bills.store'), {
                    data: submitData,
                    preserveScroll: false,
                    onError: (errors) => {
                        Object.keys(errors).forEach(key => {
                            window.showError?.(errors[key]);
                        });
                    }
                });
            }
        };

        return (
            <SidebarLayout>
                <Head title="Create Purchase Bill" />
                
                <div className="py-6 bg-gray-50 dark:bg-gray-900 min-h-screen">
                    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div className="mb-8">
                            <div className="flex items-center space-x-4">
                                <button
                                    onClick={() => router.visit(route('purchase-bills.index'))}
                                    className="p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900"
                                >
                                    <ArrowLeftIcon className="w-6 h-6" />
                                </button>
                                <div>
                                    <h1 className="text-3xl font-bold text-gray-900 dark:text-white">
                                        Create Purchase Bill
                                    </h1>
                                    <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                        Create a new purchase order with Item Master items
                                    </p>
                                </div>
                            </div>
                        </div>

                        <form onSubmit={handleSubmit} className="space-y-8">
                            {/* Basic Information Section */}
                            <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                                <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Basic Information</h2>
                                
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            PO Date *
                                        </label>
                                        <input
                                            type="date"
                                            value={data.po_date}
                                            onChange={(e) => setData('po_date', e.target.value)}
                                            required
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {errors.po_date && <div className="text-red-500 text-sm mt-1">{errors.po_date}</div>}
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            INV/CHA No.
                                        </label>
                                        <input
                                            type="text"
                                            value={data.inv_cha_no}
                                            onChange={(e) => setData('inv_cha_no', e.target.value)}
                                            placeholder="Enter invoice/challan number"
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {errors.inv_cha_no && <div className="text-red-500 text-sm mt-1">{errors.inv_cha_no}</div>}
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Supplier Invoice No.
                                        </label>
                                        <input
                                            type="text"
                                            value={data.supplier_invoice_number}
                                            onChange={(e) => setData('supplier_invoice_number', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {errors.supplier_invoice_number && (
                                            <div className="text-red-500 text-sm mt-1">{errors.supplier_invoice_number}</div>
                                        )}
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Supplier Invoice Date
                                        </label>
                                        <input
                                            type="date"
                                            value={data.supplier_invoice_date}
                                            onChange={(e) => setData('supplier_invoice_date', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {errors.supplier_invoice_date && (
                                            <div className="text-red-500 text-sm mt-1">{errors.supplier_invoice_date}</div>
                                        )}
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Expected Delivery Date
                                        </label>
                                        <input
                                            type="date"
                                            value={data.expected_delivery}
                                            onChange={(e) => setData('expected_delivery', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Vendor *
                                        </label>
                                        <select
                                            value={data.vendor_id}
                                            onChange={(e) => handleVendorChange(e.target.value)}
                                            required
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        >
                                            <option value="">Select Vendor</option>
                                            {vendors.map(vendor => (
                                                <option key={vendor.id} value={vendor.id}>
                                                    {vendor.name}
                                                </option>
                                            ))}
                                        </select>
                                        {errors.vendor_id && <div className="text-red-500 text-sm mt-1">{errors.vendor_id}</div>}
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Vendor Address
                                        </label>
                                        <textarea
                                            value={data.vendor_address}
                                            onChange={(e) => setData('vendor_address', e.target.value)}
                                            rows={2}
                                            readOnly
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Vendor GSTIN
                                        </label>
                                        <input
                                            type="text"
                                            value={data.vendor_gstin}
                                            onChange={(e) => setData('vendor_gstin', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Vendor State
                                        </label>
                                        <input
                                            type="text"
                                            value={data.vendor_state}
                                            onChange={(e) => setData('vendor_state', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Vendor State Code
                                        </label>
                                        <input
                                            type="text"
                                            maxLength={4}
                                            value={data.vendor_state_code}
                                            onChange={(e) => setData('vendor_state_code', e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                    </div>

                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Delivery Address *
                                        </label>
                                        <textarea
                                            value={data.deliver_address}
                                            onChange={(e) => setData('deliver_address', e.target.value)}
                                            rows={2}
                                            required
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {errors.deliver_address && <div className="text-red-500 text-sm mt-1">{errors.deliver_address}</div>}
                                    </div>

                                    <div className="md:col-span-2">
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                                            Attachments
                                        </label>
                                        <input
                                            type="file"
                                            multiple
                                            onChange={handleFileChange}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                        />
                                        {fileList.length > 0 && (
                                            <ul className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                                {fileList.map((file, index) => (
                                                    <li key={index}>• {file.name}</li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Items Section */}
                            <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                                <div className="mb-6">
                                    <h2 className="text-xl font-semibold text-gray-900 dark:text-white">Items from Master</h2>
                                </div>

                                <div className="overflow-x-auto">
                                    <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                        <thead className="bg-primary-600 text-white">
                                            <tr>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase">Sl. No</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-56">Category *</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-[26rem]">Item Master *</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-32">HSN</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-32">Unit Type</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-32">Quantity *</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-36">Unit Price *</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-32">Discount %</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-24">GST %</th>
                                                <th className="px-4 py-3 text-left text-xs font-medium uppercase min-w-36">Amount</th>
                                                <th className="px-4 py-3 text-center text-xs font-medium uppercase min-w-20">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                            {data.items.map((item, index) => {
                                                const selectedItem = itemMap.get(item.item_id);
                                                const selectedItemLabel = selectedItem ? getItemLabel(selectedItem) : 'Selected item';
                                                return (
                                                    <tr key={index} className="hover:bg-gray-50 dark:hover:bg-gray-700">
                                                        <td className="px-4 py-3 text-sm">{index + 1}</td>
                                                        <td className="px-4 py-3">
                                                            <select
                                                                value={item.category_id || ''}
                                                                onChange={(e) => updateItem(index, 'category_id', e.target.value)}
                                                                required
                                                                className="w-56 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm"
                                                            >
                                                                <option value="">Select Category</option>
                                                                {categoryOptions.map((category) => (
                                                                    <option key={category.id} value={category.id}>{category.name}</option>
                                                                ))}
                                                            </select>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {item.item_id && !item.item_picker_open ? (
                                                                <div className="flex items-center justify-between gap-2 w-[26rem]">
                                                                    <p className="text-sm text-gray-900 dark:text-white truncate font-medium">
                                                                        {item.item_search || selectedItemLabel}
                                                                    </p>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => {
                                                                            updateItem(index, 'item_picker_open', true);
                                                                            void refreshItems();
                                                                        }}
                                                                        className="text-xs px-2 py-1 rounded border border-primary-300 text-primary-700 hover:bg-primary-50 dark:border-primary-500 dark:text-primary-300 dark:hover:bg-primary-900/20"
                                                                    >
                                                                        Change
                                                                    </button>
                                                                </div>
                                                            ) : (
                                                                <div className="space-y-2 w-[26rem]">
                                                                    <input
                                                                        type="text"
                                                                        value={item.item_search || ''}
                                                                        onChange={(e) => updateItem(index, 'item_search', e.target.value)}
                                                                        onFocus={() => { void refreshItems(); }}
                                                                        placeholder="Search by code, name or rate"
                                                                        disabled={!item.category_id}
                                                                        className="w-full px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white disabled:bg-gray-100 dark:bg-gray-700 dark:disabled:bg-gray-800 text-gray-900 dark:text-white text-sm"
                                                                    />
                                                                    <select
                                                                        value={item.item_id}
                                                                        onChange={(e) => updateItem(index, 'item_id', e.target.value)}
                                                                        onFocus={() => { void refreshItems(); }}
                                                                        disabled={!item.category_id}
                                                                        className="w-full px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white disabled:bg-gray-100 dark:bg-gray-700 dark:disabled:bg-gray-800 text-gray-900 dark:text-white text-sm"
                                                                    >
                                                                        <option value="">{item.category_id ? 'Select Item' : 'Select category first'}</option>
                                                                        {getFilteredItemsForRow(item).map((itm) => (
                                                                            <option key={itm.id} value={itm.id}>{`${getItemLabel(itm)} (Rs. ${parseFloat(itm.default_unit_price || itm.unit_price || 0).toFixed(2)})`}</option>
                                                                        ))}
                                                                    </select>
                                                                </div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 min-w-32">
                                                            <input
                                                                type="text"
                                                                value={item.hsn_code || ''}
                                                                readOnly
                                                                className="w-full px-2 py-1 border border-gray-300 dark:border-gray-600 rounded bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white text-sm"
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 min-w-32 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">
                                                            {selectedItem?.unit_type || '-'}
                                                        </td>
                                                        <td className="px-4 py-3 min-w-32">
                                                            <input
                                                                type="number"
                                                                value={item.quantity}
                                                                onChange={(e) => updateItem(index, 'quantity', e.target.value)}
                                                                min="0"
                                                                step="0.01"
                                                                required
                                                                className="w-28 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm"
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 min-w-36">
                                                            <input
                                                                type="number"
                                                                value={item.unit_price}
                                                                min="0"
                                                                step="0.01"
                                                                required
                                                                readOnly
                                                                className="w-32 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white text-sm"
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 min-w-32">
                                                            <input
                                                                type="number"
                                                                value={item.discount_percentage}
                                                                onChange={(e) => updateItem(index, 'discount_percentage', e.target.value)}
                                                                min="0"
                                                                max="100"
                                                                step="0.01"
                                                                className="w-28 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm"
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 min-w-24 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">
                                                            {item.gst_percentage}%
                                                        </td>
                                                        <td className="px-4 py-3 min-w-36 text-sm font-medium text-gray-900 dark:text-white whitespace-nowrap">
                                                            {formatCurrency(item.amount)}
                                                        </td>
                                                        <td className="px-4 py-3 min-w-20 text-center">
                                                            {data.items.length > 1 && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => removeItem(index)}
                                                                    className="text-red-600 hover:text-red-900 dark:hover:text-red-400"
                                                                >
                                                                    <TrashIcon className="w-4 h-4" />
                                                                </button>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="mt-4 flex justify-end">
                                    <button
                                        type="button"
                                        onClick={addItem}
                                        className="inline-flex items-center px-3 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg transition-colors duration-200"
                                    >
                                        <PlusIcon className="w-4 h-4 mr-2" />
                                        Add Item
                                    </button>
                                </div>
                            </div>

                            {/* GST and Totals Section */}
                            <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                                <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Taxes & Totals</h2>
                                
                                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Subtotal</label>
                                        <input type="text" value={formatCurrency(data.subtotal)} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Delivery Charges</label>
                                        <input type="number" value={data.delivery_charges} onChange={(e) => setData('delivery_charges', e.target.value)} min="0" step="0.01" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Discount</label>
                                        <input type="number" value={data.discount} onChange={(e) => setData('discount', e.target.value)} min="0" step="0.01" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Round Off</label>
                                        <input type="number" value={data.round_off} onChange={(e) => setData('round_off', e.target.value)} min="0" step="0.01" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">GST Type (auto)</label>
                                        <select
                                            value={data.gst_type}
                                            onChange={(e) => handleGstTypeChange(e.target.value)}
                                            className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white"
                                            title="Derived from company vs vendor GST state codes"
                                        >
                                            <option value="intra">INTRA (CGST+SGST)</option>
                                            <option value="inter">INTER (IGST)</option>
                                        </select>
                                        <p className="text-xs text-gray-500 mt-1">Based on company state vs vendor state (WB=19).</p>
                                    </div>
                                    {data.gst_type === 'intra' ? (
                                        <>
                                            <div>
                                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">CGST % (from lines)</label>
                                                <input type="number" value={data.cgst_percentage} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                            </div>
                                            <div>
                                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">SGST % (from lines)</label>
                                                <input type="number" value={data.sgst_percentage} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                            </div>
                                        </>
                                    ) : (
                                        <div>
                                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">IGST % (from lines)</label>
                                            <input type="number" value={data.igst_percentage} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                        </div>
                                    )}
                                </div>
                                {(errors.items || errors.gst_rule) && (
                                    <div className="mb-4 text-sm text-red-600">{errors.items || errors.gst_rule}</div>
                                )}

                                <div className="grid grid-cols-2 md:grid-cols-4 gap-4 p-4 bg-primary-50 dark:bg-primary-900/30 rounded-lg">
                                    <div>
                                        <p className="text-sm text-gray-600 dark:text-gray-400">Gross Amount</p>
                                        <p className="text-xl font-bold text-gray-900 dark:text-white">{formatCurrency(data.gross_amount)}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-gray-600 dark:text-gray-400">GST Amount</p>
                                        <p className="text-xl font-bold text-gray-900 dark:text-white">{formatCurrency((parseFloat(data.cgst_amount || 0) + parseFloat(data.sgst_amount || 0) + parseFloat(data.igst_amount || 0)))}</p>
                                    </div>
                                    <div>
                                        <p className="text-sm text-gray-600 dark:text-gray-400">TCS Amount</p>
                                        <p className="text-xl font-bold text-gray-900 dark:text-white">{formatCurrency(data.tcs_amount)}</p>
                                    </div>
                                    <div className="border-l-2 border-primary-600 pl-4">
                                        <p className="text-sm text-gray-600 dark:text-gray-400">Total Amount</p>
                                        <p className="text-2xl font-bold text-primary-600 dark:text-primary-400">{formatCurrency(data.total)}</p>
                                    </div>
                                </div>
                            </div>

                            {/* Notes Section */}
                            <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                                <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Additional Info</h2>
                                
                                <div className="space-y-4">
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Terms</label>
                                        <textarea value={data.terms} onChange={(e) => setData('terms', e.target.value)} rows="3" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Notes</label>
                                        <textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows="3" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Reference</label>
                                        <input type="text" value={data.reference} onChange={(e) => setData('reference', e.target.value)} placeholder="Optional reference" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    </div>
                                </div>
                            </div>

                            {/* Submit */}
                            <div className="flex gap-4">
                                <button type="submit" disabled={processing} className="px-6 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 font-medium">
                                    {processing ? 'Creating...' : 'Create Purchase Bill'}
                                </button>
                                <button type="button" onClick={() => router.visit(route('purchase-bills.index'))} className="px-6 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 font-medium">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </SidebarLayout>
        );
    }
