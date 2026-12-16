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
    const snapshot = !!item?.gst_rate_snapshot;
    const classification = normalizeClassification(snapshot
        ? (item?.gst_classification || master?.classification || 'taxable')
        : (master?.classification || item?.gst_classification || 'taxable'));
    let cgst = snapshot ? (parseFloat(item?.cgst_rate ?? 0) || 0) : (parseFloat(master?.cgst_percentage ?? 0) || 0);
    let sgst = snapshot ? (parseFloat(item?.sgst_rate ?? 0) || 0) : (parseFloat(master?.sgst_percentage ?? 0) || 0);
    let igst = snapshot ? (parseFloat(item?.igst_rate ?? 0) || 0) : (parseFloat(master?.igst_percentage ?? 0) || 0);
    let gstPercentage = snapshot
        ? (parseFloat(item?.gst_percentage ?? item?.gst_rate ?? 0) || 0)
        : (master
            ? (igst > 0 ? igst : parseFloat(master.gst_percentage ?? 0) || 0)
            : parseFloat(item?.gst_percentage ?? 0) || 0);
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
        gst_master: rates.master || row.gst_master || null,
        taxable_amount: taxable,
        cgst_amount: cgst,
        sgst_amount: sgst,
        igst_amount: igst,
        total_gst: totalGst,
        net_rate: qty > 0 ? round2(taxable / qty) : 0,
        amount: round2(taxable + totalGst),
    };
};

export default function Edit({ purchaseBill, lineItems = [], vendors, items: allItems = [], flash, companyStateCode = '', companyState = '' }) {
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
    const getItemLabelById = (id) => {
        const matchedItem = allItems.find((item) => String(item.id) === String(id));
        return matchedItem ? getItemLabel(matchedItem) : '';
    };

    const getCategoryIdByItemId = (id) => {
        const matchedItem = allItems.find((item) => String(item.id) === String(id));
        return matchedItem?.category_id ? String(matchedItem.category_id) : '';
    };

    const savedItems = lineItems.length ? lineItems : (purchaseBill.items || []);
    const dateInputValue = (value) => value ? String(value).slice(0, 10) : '';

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

    const { data, setData, transform, post, processing, errors } = useForm({
        po_date: dateInputValue(purchaseBill.po_date) || new Date().toISOString().split('T')[0],
        inv_cha_no: purchaseBill.inv_cha_no || '',
        supplier_invoice_number: purchaseBill.supplier_invoice_number || '',
        supplier_invoice_date: dateInputValue(purchaseBill.supplier_invoice_date),
        status: purchaseBill.status || 'draft',
        vendor_id: purchaseBill.vendor_id || '',
        vendor_address: purchaseBill.vendor_address || '',
        vendor_gstin: purchaseBill.vendor_gstin || purchaseBill.vendor?.gst_number || '',
        vendor_state: purchaseBill.vendor_state || purchaseBill.vendor?.state || '',
        vendor_state_code: purchaseBill.vendor_state_code || purchaseBill.vendor?.state_code || '',
        place_of_supply: purchaseBill.place_of_supply || '',
        place_of_supply_code: purchaseBill.place_of_supply_code || '',
        deliver_address: purchaseBill.deliver_address || '',
        expected_delivery: dateInputValue(purchaseBill.expected_delivery),
        attachments: [],
        remove_attachment_paths: '[]',
        items: savedItems.length
            ? savedItems.map((item) => {
                const itemId = item.item_id ? String(item.item_id) : '';
                const catalogItem = itemId ? allItems.find((catalog) => String(catalog.id) === itemId) : null;
                const gstRate = Number(item.gst_rate > 0 ? item.gst_rate : item.gst_percentage || 0);
                const hasSnapshot = item.gst_rate_snapshot ?? (
                    !!item.gst_classification || gstRate > 0 || Number(item.cgst_rate || 0) > 0
                    || Number(item.sgst_rate || 0) > 0 || Number(item.igst_rate || 0) > 0
                );
                return {
                    line_id: item.line_id || item.purchase_bill_item_id || '',
                    category_id: item.category_id ? String(item.category_id) : (itemId ? getCategoryIdByItemId(itemId) : ''),
                    item_id: itemId,
                    item_search: itemId ? getItemLabelById(itemId) : (item.product_name || ''),
                    item_picker_open: !itemId,
                    unit_id: item.unit_id || '',
                    unit_name: item.unit_name || '',
                    hsn_code: (item.hsn_code || item.hsn || catalogItem?.hsn_code || '').trim(),
                    quantity: String(item.quantity ?? '0'),
                    unit_price: String(item.unit_price ?? '0'),
                    discount_percentage: String(item.discount_percentage ?? '0'),
                    net_rate: parseFloat(item.net_rate ?? 0),
                    amount: parseFloat(item.amount ?? item.total ?? 0),
                    gst_percentage: gstRate,
                    gst_classification: item.gst_classification || '',
                    gst_master_id: item.gst_master_id || '',
                    gst_rate_snapshot: !!hasSnapshot,
                    cgst_rate: Number(item.cgst_rate || 0),
                    sgst_rate: Number(item.sgst_rate || 0),
                    igst_rate: Number(item.igst_rate || 0),
                };
            })
            : [{ category_id: '', item_id: '', item_search: '', item_picker_open: true, hsn_code: '', quantity: '0', unit_price: '0', discount_percentage: '0', net_rate: 0, amount: 0, gst_percentage: 0, gst_rate_snapshot: false }],
        subtotal: String(purchaseBill.subtotal ?? '0'),
        delivery_charges: String(purchaseBill.delivery_charges ?? '0'),
        gst_type: purchaseBill.gst_type || 'intra',
        cgst_percentage: String(purchaseBill.cgst_percentage ?? '9'),
        sgst_percentage: String(purchaseBill.sgst_percentage ?? '9'),
        igst_percentage: String(purchaseBill.igst_percentage ?? '0'),
        tcs_percentage: String(purchaseBill.tcs_percentage ?? '0'),
        round_off: String(purchaseBill.round_off ?? '0'),
        gross_amount: String(purchaseBill.gross_amount ?? '0'),
        discount: String(purchaseBill.discount ?? '0'),
        total: String(purchaseBill.total ?? '0'),
        net_amount: String(purchaseBill.net_amount ?? '0'),
        terms: purchaseBill.terms || '',
        notes: purchaseBill.notes || '',
        reference: purchaseBill.reference || '',
        itc_eligible: !!purchaseBill.itc_eligible,
        is_gst_document: purchaseBill.is_gst_document !== false,
        tcs_amount: String(purchaseBill.tcs_amount ?? '0'),
    });

    const [fileList, setFileList] = useState([]);
    const [removedAttachmentPaths, setRemovedAttachmentPaths] = useState([]);

    const statusOptions = [
        { value: 'draft', label: 'Draft' },
        { value: 'sent', label: 'Sent' },
        { value: 'received', label: 'Received' },
        { value: 'completed', label: 'Completed' },
        { value: 'cancelled', label: 'Cancelled' },
    ];

    const itemMap = useMemo(() => {
        const map = new Map();
        liveItems.forEach((item) => map.set(String(item.id), item));
        return map;
    }, [liveItems]);

    useEffect(() => {
        setLiveItems(allItems || []);
    }, [allItems]);

    const recalculateRow = (row) => {
        const qty = parseFloat(row.quantity) || 0;
        const rate = parseFloat(row.unit_price) || 0;
        const discountPct = parseFloat(row.discount_percentage) || 0;
        const netRate = rate - (rate * discountPct / 100);
        const amount = netRate * qty;

        return {
            ...row,
            net_rate: Number(netRate.toFixed(2)),
            amount: Number(amount.toFixed(2)),
        };
    };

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
                    const preserveSnapshot = !!nextRow.gst_rate_snapshot;
                    const latestHsn = (preserveSnapshot ? nextRow.hsn_code : latest.hsn_code) || latest.hsn_code || '';
                    const latestGst = preserveSnapshot ? parseFloat(nextRow.gst_percentage || 0) : parseFloat(latest.gst_percentage || 0);
                    const latestUnitPrice = preserveSnapshot
                        ? String(nextRow.unit_price ?? 0)
                        : String(latest.default_unit_price ?? latest.unit_price ?? 0);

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

    useEffect(() => {
        if (flash?.success) window.showSuccess?.(flash.success);
        if (flash?.error) window.showError?.(flash.error);
    }, [flash]);

    const handleVendorChange = (vendorId) => {
        const vendor = vendors.find((v) => String(v.id) === String(vendorId));
        setData((prev) => ({
            ...prev,
            vendor_id: vendorId,
            vendor_address: vendor ? vendor.address || '' : '',
            vendor_gstin: vendor ? vendor.gst_number || '' : '',
            vendor_state: vendor ? vendor.state || '' : '',
            vendor_state_code: vendor ? normalizeStateCode(vendor.state_code, vendor.state) || vendor.state_code || '' : '',
            place_of_supply: vendor ? vendor.state || '' : '',
            place_of_supply_code: vendor ? normalizeStateCode(vendor.state_code, vendor.state) || vendor.state_code || '' : '',
        }));
    };

    const handleFileChange = (e) => {
        const files = Array.from(e.target.files || []);
        setFileList(files);
        setData('attachments', files);
    };

    const removeExistingAttachment = (path) => {
        if (!path) return;
        setRemovedAttachmentPaths((current) => {
            const next = current.includes(path)
                ? current.filter((item) => item !== path)
                : [...current, path];
            setData('remove_attachment_paths', JSON.stringify(next));
            return next;
        });
    };

    const addItem = () => {
        setData('items', [
            ...data.items,
            { category_id: '', item_id: '', item_search: '', item_picker_open: true, hsn_code: '', quantity: '0', unit_price: '0', discount_percentage: '0', net_rate: 0, amount: 0, gst_percentage: 0, gst_rate_snapshot: false },
        ]);
    };

    const removeItem = (index) => {
        if (data.items.length <= 1) return;
        setData('items', data.items.filter((_, i) => i !== index));
    };

    const updateItem = (index, field, value) => {
        const newItems = [...data.items];
        newItems[index][field] = value;

        if (field === 'item_id') {
            const selected = itemMap.get(value);
            if (selected) {
                newItems[index].category_id = selected.category_id ? String(selected.category_id) : '';
                newItems[index].item_search = getItemLabel(selected);
                newItems[index].item_picker_open = false;
                newItems[index].hsn_code = selected.hsn_code || '';
                newItems[index].gst_percentage = parseFloat(selected.gst_percentage || 0);
                newItems[index].gst_classification = selected.gst_master?.classification || selected.gst_classification || 'taxable';
                newItems[index].gst_master_id = selected.gst_master_id || '';
                newItems[index].gst_rate_snapshot = false;
                newItems[index].cgst_rate = 0;
                newItems[index].sgst_rate = 0;
                newItems[index].igst_rate = 0;
                newItems[index].unit_id = selected.primary_unit_id ? String(selected.primary_unit_id) : '';
                newItems[index].unit_name = selected.unit_type || '';
                newItems[index].unit_price = String(selected.default_unit_price || 0);
            } else {
                newItems[index].item_search = '';
                newItems[index].item_picker_open = true;
                newItems[index].hsn_code = '';
                newItems[index].gst_percentage = 0;
                newItems[index].gst_classification = '';
                newItems[index].gst_master_id = '';
                newItems[index].gst_rate_snapshot = false;
                newItems[index].unit_price = '0';
            }
        }

        if (field === 'category_id') {
            newItems[index].item_id = '';
            newItems[index].item_search = '';
            newItems[index].item_picker_open = true;
            newItems[index].hsn_code = '';
            newItems[index].gst_percentage = 0;
            newItems[index].gst_classification = '';
            newItems[index].gst_master_id = '';
            newItems[index].gst_rate_snapshot = false;
            newItems[index].unit_price = '0';
        }

        newItems[index] = recalculateRow(newItems[index]);

        setData('items', newItems);
    };

    useEffect(() => {
        const deliveryCharges = parseFloat(data.delivery_charges) || 0;
        const supply = resolveSupplyType(
            companyStateCode,
            data.vendor_state_code || purchaseBill.vendor_state_code || purchaseBill.vendor?.state_code,
            companyState,
            data.vendor_state || purchaseBill.vendor_state || purchaseBill.vendor?.state
        );
        const supplyType = supply.supplyType === 'unknown' ? (data.gst_type || 'intra') : supply.supplyType;
        const pricedItems = data.items.map((row) => {
            const catalog = liveItems.find((itm) => String(itm.id) === String(row.item_id));
            const snapshot = !!row.gst_rate_snapshot;
            return calcLineFromItem({
                ...row,
                gst_master: snapshot ? null : (row.gst_master || catalog?.gst_master || catalog?.gstMaster),
                gst_classification: snapshot ? row.gst_classification : (row.gst_classification || catalog?.gst_classification),
                gst_master_id: snapshot ? row.gst_master_id : (row.gst_master_id || catalog?.gst_master_id),
                gst_percentage: snapshot ? row.gst_percentage : (catalog?.gst_master?.igst_percentage ?? catalog?.gst_master?.gst_percentage ?? catalog?.gst_percentage ?? row.gst_percentage),
            }, supplyType);
        });
        const taxableSum = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.taxable_amount) || 0), 0));
        const cgstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.cgst_amount) || 0), 0));
        const sgstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.sgst_amount) || 0), 0));
        const igstAmount = round2(pricedItems.reduce((sum, item) => sum + (parseFloat(item.igst_amount) || 0), 0));
        const gstAmount = round2(cgstAmount + sgstAmount + igstAmount);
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
            const needsLineSync = prev.items.some((row, idx) =>
                String(row.amount) !== String(pricedItems[idx]?.amount)
                || String(row.total_gst || 0) !== String(pricedItems[idx]?.total_gst || 0)
                || String(row.gst_percentage || 0) !== String(pricedItems[idx]?.gst_percentage || 0)
            );
            return {
                ...prev,
                ...(needsLineSync ? { items: pricedItems } : {}),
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
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data.items, data.delivery_charges, data.tcs_percentage, data.round_off, data.discount, companyStateCode, companyState, liveItems]);

    const handleSubmit = (e) => {
        e.preventDefault();

        const hasValidItems = data.items.some((item) => item.item_id && parseFloat(item.quantity) > 0);
        if (!hasValidItems) {
            window.showError?.('Please add at least one item from Item Master');
            return;
        }

        const incomplete = data.items.find((item) => {
            if (!item.item_id || !(parseFloat(item.quantity) > 0)) return false;
            const rates = resolveItemRates(item);
            if (isZeroRatedClassification(rates.classification)) return false;
            return rates.gstPercentage <= 0 && rates.cgst <= 0 && rates.sgst <= 0 && rates.igst <= 0;
        });
        if (incomplete) {
            window.showError?.('Product GST Master is incomplete (0% taxable). Assign GST 5%/12%/18%/28% or Nil/Exempt/Non-GST in Product Master.');
            return;
        }

        const resolvedItems = data.items.map((item) => {
            const catalogItem = liveItems.find((catalog) => String(catalog.id) === String(item.item_id));
            return {
                ...item,
                hsn_code: (item.hsn_code || catalogItem?.hsn_code || '').trim(),
            };
        });
        const hasMissingHsn = resolvedItems.some((item) => item.item_id && !item.hsn_code);
        if (hasMissingHsn) {
            window.showError?.('HSN Code is required for this product.');
            return;
        }

        const submitData = {
            _method: 'PUT',
            po_date: data.po_date,
            inv_cha_no: data.inv_cha_no || '',
            supplier_invoice_number: data.supplier_invoice_number || '',
            supplier_invoice_date: data.supplier_invoice_date || '',
            status: data.status || 'draft',
            vendor_id: data.vendor_id,
            vendor_address: data.vendor_address,
            vendor_gstin: data.vendor_gstin || '',
            vendor_state: data.vendor_state || '',
            vendor_state_code: data.vendor_state_code || '',
            place_of_supply: data.place_of_supply || data.vendor_state || '',
            place_of_supply_code: data.place_of_supply_code || data.vendor_state_code || '',
            deliver_address: data.deliver_address,
            expected_delivery: data.expected_delivery || '',
            remove_attachment_paths: JSON.stringify(removedAttachmentPaths),
            items: resolvedItems.map((item) => ({
                line_id: item.line_id || null,
                item_id: item.item_id,
                unit_id: item.unit_id || null,
                hsn_code: item.hsn_code,
                quantity: parseFloat(item.quantity) || 0,
                unit_price: parseFloat(item.unit_price) || 0,
                discount_percentage: parseFloat(item.discount_percentage) || 0,
                gst_percentage: parseFloat(item.gst_percentage) || 0,
                gst_classification: item.gst_classification || '',
                gst_master_id: item.gst_master_id || null,
                gst_rate_snapshot: !!item.gst_rate_snapshot,
                cgst_rate: parseFloat(item.cgst_rate) || 0,
                sgst_rate: parseFloat(item.sgst_rate) || 0,
                igst_rate: parseFloat(item.igst_rate) || 0,
            })),
            subtotal: parseFloat(data.subtotal) || 0,
            delivery_charges: parseFloat(data.delivery_charges) || 0,
            gst_type: data.gst_type || 'intra',
            cgst_percentage: parseFloat(data.cgst_percentage) || 0,
            sgst_percentage: parseFloat(data.sgst_percentage) || 0,
            igst_percentage: parseFloat(data.igst_percentage) || 0,
            cgst_amount: parseFloat(data.cgst_amount) || 0,
            sgst_amount: parseFloat(data.sgst_amount) || 0,
            igst_amount: parseFloat(data.igst_amount) || 0,
            itc_eligible: !!data.itc_eligible,
            is_gst_document: !!data.is_gst_document,
            tcs_percentage: parseFloat(data.tcs_percentage) || 0,
            tcs_amount: parseFloat(data.tcs_amount) || 0,
            round_off: parseFloat(data.round_off) || 0,
            gross_amount: parseFloat(data.gross_amount) || 0,
            discount: parseFloat(data.discount) || 0,
            total: parseFloat(data.total) || 0,
            net_amount: parseFloat(data.net_amount) || 0,
            terms: data.terms || '',
            notes: data.notes || '',
            reference: data.reference || '',
        };

        transform(() => submitData);

        if (data.attachments && data.attachments.length > 0) {
            post(route('purchase-bills.update', purchaseBill.id), {
                forceFormData: true,
                preserveScroll: false,
                onError: (formErrors) => {
                    Object.keys(formErrors).forEach((key) => window.showError?.(formErrors[key]));
                },
                onSuccess: () => window.showSuccess?.('Purchase bill updated successfully.'),
            });
            return;
        }

        post(route('purchase-bills.update', purchaseBill.id), {
            preserveScroll: false,
            onError: (formErrors) => {
                Object.keys(formErrors).forEach((key) => window.showError?.(formErrors[key]));
            },
            onSuccess: () => window.showSuccess?.('Purchase bill updated successfully.'),
        });
    };

    return (
        <SidebarLayout>
            <Head title={`Edit Purchase Bill ${purchaseBill.po_number}`} />

            <div className="py-6 bg-gray-50 dark:bg-gray-900 min-h-screen">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="mb-8">
                        <div className="flex items-center space-x-4">
                            <button
                                type="button"
                                onClick={() => router.visit(route('purchase-bills.index'))}
                                className="p-2 text-gray-600 dark:text-gray-400 hover:text-gray-900"
                            >
                                <ArrowLeftIcon className="w-6 h-6" />
                            </button>
                            <div>
                                <h1 className="text-3xl font-bold text-gray-900 dark:text-white">
                                    Edit Purchase Bill {purchaseBill.po_number}
                                </h1>
                                <p className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                    Update purchase order details and specifications
                                </p>
                            </div>
                        </div>
                    </div>

                    {purchaseBill.supplier_tax_mismatch && (
                        <div className="mb-6 rounded-lg border border-amber-300 bg-amber-50 dark:border-amber-700 dark:bg-amber-950/40 px-4 py-3">
                            <p className="text-sm font-medium text-amber-900 dark:text-amber-200">Supplier GST mismatch</p>
                            <p className="mt-1 text-sm text-amber-800 dark:text-amber-300">
                                Entered supplier GST differs from system-calculated GST by more than ₹0.05. Review totals before saving.
                            </p>
                        </div>
                    )}

                    <form onSubmit={handleSubmit} className="space-y-8">
                        <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                            <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Basic Information</h2>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">PO Date *</label>
                                    <input type="date" value={data.po_date} onChange={(e) => setData('po_date', e.target.value)} required className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.po_date && <div className="text-red-500 text-sm mt-1">{errors.po_date}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Status</label>
                                    <select value={data.status} onChange={(e) => setData('status', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        {statusOptions.map((option) => (
                                            <option key={option.value} value={option.value}>{option.label}</option>
                                        ))}
                                    </select>
                                    {errors.status && <div className="text-red-500 text-sm mt-1">{errors.status}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Vendor *</label>
                                    <select value={data.vendor_id} onChange={(e) => handleVendorChange(e.target.value)} required className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                        <option value="">Select Vendor</option>
                                        {vendors.map((vendor) => (
                                            <option key={vendor.id} value={vendor.id}>{vendor.name}</option>
                                        ))}
                                    </select>
                                    {errors.vendor_id && <div className="text-red-500 text-sm mt-1">{errors.vendor_id}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">INV/CHA No.</label>
                                    <input type="text" value={data.inv_cha_no} onChange={(e) => setData('inv_cha_no', e.target.value)} placeholder="Enter invoice/challan number" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.inv_cha_no && <div className="text-red-500 text-sm mt-1">{errors.inv_cha_no}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Supplier Invoice No.</label>
                                    <input type="text" value={data.supplier_invoice_number} onChange={(e) => setData('supplier_invoice_number', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.supplier_invoice_number && <div className="text-red-500 text-sm mt-1">{errors.supplier_invoice_number}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Supplier Invoice Date</label>
                                    <input type="date" value={data.supplier_invoice_date} onChange={(e) => setData('supplier_invoice_date', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.supplier_invoice_date && <div className="text-red-500 text-sm mt-1">{errors.supplier_invoice_date}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Vendor Address *</label>
                                    <textarea value={data.vendor_address} onChange={(e) => setData('vendor_address', e.target.value)} rows={2} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                    {errors.vendor_address && <div className="text-red-500 text-sm mt-1">{errors.vendor_address}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Vendor GSTIN</label>
                                    <input type="text" value={data.vendor_gstin} onChange={(e) => setData('vendor_gstin', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.vendor_gstin && <div className="text-red-500 text-sm mt-1">{errors.vendor_gstin}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Vendor State</label>
                                    <input type="text" value={data.vendor_state} onChange={(e) => setData('vendor_state', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.vendor_state && <div className="text-red-500 text-sm mt-1">{errors.vendor_state}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Vendor State Code</label>
                                    <input type="text" maxLength={4} value={data.vendor_state_code} onChange={(e) => setData('vendor_state_code', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.vendor_state_code && <div className="text-red-500 text-sm mt-1">{errors.vendor_state_code}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Delivery Address *</label>
                                    <textarea value={data.deliver_address} onChange={(e) => setData('deliver_address', e.target.value)} rows={2} required className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.deliver_address && <div className="text-red-500 text-sm mt-1">{errors.deliver_address}</div>}
                                </div>

                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Expected Delivery Date</label>
                                    <input type="date" value={data.expected_delivery} onChange={(e) => setData('expected_delivery', e.target.value)} className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                    {errors.expected_delivery && <div className="text-red-500 text-sm mt-1">{errors.expected_delivery}</div>}
                                </div>
                            </div>

                            <div className="mt-6">
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Add Files to Purchase Order</label>
                                <div className="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg p-6 hover:border-primary-400 dark:hover:border-primary-500 transition-colors duration-200">
                                    <input type="file" id="attachments" multiple onChange={handleFileChange} className="hidden" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" />
                                    <label htmlFor="attachments" className="cursor-pointer flex flex-col items-center justify-center">
                                        <span className="text-sm text-gray-600 dark:text-gray-400">Click to select files or drag and drop</span>
                                        <span className="text-xs text-gray-500 dark:text-gray-500 mt-1">PDF, DOC, XLS, JPG, PNG up to 10MB each</span>
                                    </label>
                                </div>
                                {(purchaseBill.attachments || []).length > 0 && (
                                    <div className="mt-3">
                                        <p className="text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Existing Attachments</p>
                                        <ul className="space-y-2 text-sm">
                                            {(purchaseBill.attachments || []).map((attachment, index) => {
                                                const isRemoved = removedAttachmentPaths.includes(attachment.path);
                                                return (
                                                    <li key={`${attachment.path || attachment.name}-${index}`} className="flex items-center justify-between gap-3 rounded border border-gray-200 dark:border-gray-700 px-3 py-2">
                                                        <a href={attachment.path ? `/storage/${attachment.path}` : '#'} target="_blank" rel="noreferrer" className={`truncate text-primary-600 ${isRemoved ? 'line-through opacity-50' : ''}`}>
                                                            {attachment.name || 'Attachment'}
                                                        </a>
                                                        <button type="button" onClick={() => removeExistingAttachment(attachment.path)} className="text-xs text-red-600 hover:text-red-800">
                                                            {isRemoved ? 'Restore' : 'Remove'}
                                                        </button>
                                                    </li>
                                                );
                                            })}
                                        </ul>
                                    </div>
                                )}
                                {fileList.length > 0 && (
                                    <ul className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                                        {fileList.map((file, index) => (
                                            <li key={index}>- {file.name}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>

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
                                                    <td className="px-4 py-3 min-w-32 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">{selectedItem?.unit_type || '-'}</td>
                                                    <td className="px-4 py-3 min-w-32">
                                                        <input type="number" value={item.quantity} onChange={(e) => updateItem(index, 'quantity', e.target.value)} min="0" step="0.01" required className="w-28 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm" />
                                                    </td>
                                                    <td className="px-4 py-3 min-w-36">
                                                        <input type="number" value={item.unit_price} min="0" step="0.01" required readOnly className="w-32 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white text-sm" />
                                                    </td>
                                                    <td className="px-4 py-3 min-w-32">
                                                        <input type="number" value={item.discount_percentage} onChange={(e) => updateItem(index, 'discount_percentage', e.target.value)} min="0" max="100" step="0.01" className="w-28 px-2 py-1 border border-gray-300 dark:border-gray-600 rounded focus:ring-1 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white text-sm" />
                                                    </td>
                                                    <td className="px-4 py-3 min-w-24 text-sm text-gray-700 dark:text-gray-300 whitespace-nowrap">{item.gst_percentage}%</td>
                                                    <td className="px-4 py-3 min-w-36 text-sm font-medium text-gray-900 dark:text-white whitespace-nowrap">{formatCurrency(item.amount)}</td>
                                                    <td className="px-4 py-3 min-w-20 text-center">
                                                        {data.items.length > 1 && (
                                                            <button type="button" onClick={() => removeItem(index)} className="text-red-600 hover:text-red-900 dark:hover:text-red-400">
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

                                        <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                            <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Taxes &amp; Totals</h2>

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
                                    <input type="number" value={data.round_off} onChange={(e) => setData('round_off', e.target.value)} step="0.01" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">GST Type (Auto)</label>
                                    <select value={data.gst_type} readOnly className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white">
                                        <option value="intra">INTRA (CGST+SGST)</option>
                                        <option value="inter">INTER (IGST)</option>
                                    </select>
                                    <p className="text-xs text-gray-500 mt-1">Derived from company and vendor state codes.</p>
                                </div>
                                {data.gst_type === 'intra' ? (
                                    <>
                                        <div>
                                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">CGST</label>
                                            <div className="grid grid-cols-2 gap-2">
                                                <input type="number" value={data.cgst_percentage} readOnly aria-label="CGST percentage" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                                <input type="text" value={formatCurrency(data.cgst_amount)} readOnly aria-label="CGST amount" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                            </div>
                                        </div>
                                        <div>
                                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">SGST</label>
                                            <div className="grid grid-cols-2 gap-2">
                                                <input type="number" value={data.sgst_percentage} readOnly aria-label="SGST percentage" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                                <input type="text" value={formatCurrency(data.sgst_amount)} readOnly aria-label="SGST amount" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                            </div>
                                        </div>
                                    </>
                                ) : (
                                    <div>
                                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">IGST</label>
                                        <div className="grid grid-cols-2 gap-2">
                                            <input type="number" value={data.igst_percentage} readOnly aria-label="IGST percentage" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                            <input type="text" value={formatCurrency(data.igst_amount)} readOnly aria-label="IGST amount" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-50 dark:bg-gray-600 text-gray-900 dark:text-white" />
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 bg-primary-50 dark:bg-primary-900/30 rounded-lg">
                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Total GST</p>
                                    <p className="text-xl font-bold text-gray-900 dark:text-white">{formatCurrency((parseFloat(data.cgst_amount || 0) + parseFloat(data.sgst_amount || 0) + parseFloat(data.igst_amount || 0)))}</p>
                                </div>
                                <div>
                                    <p className="text-sm text-gray-600 dark:text-gray-400">Grand Total</p>
                                    <p className="text-2xl font-bold text-primary-600 dark:text-primary-400">{formatCurrency(data.total)}</p>
                                </div>
                                <div className="flex flex-col gap-2 text-sm text-gray-700 dark:text-gray-300">
                                    <label className="flex items-center gap-2"><input type="checkbox" checked={data.itc_eligible} onChange={(e) => setData('itc_eligible', e.target.checked)} />Eligible for ITC</label>
                                    <label className="flex items-center gap-2"><input type="checkbox" checked={data.is_gst_document} onChange={(e) => setData('is_gst_document', e.target.checked)} />GST Purchase Document</label>
                                </div>
                            </div>
                        </div>

                        <div className="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-6">
                            <h2 className="text-xl font-semibold text-gray-900 dark:text-white mb-6">Terms & Notes</h2>

                            <div className="space-y-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Terms & Conditions</label>
                                    <textarea value={data.terms} onChange={(e) => setData('terms', e.target.value)} rows="3" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Customer Notes</label>
                                    <textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows="3" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Reference #</label>
                                    <input type="text" value={data.reference} onChange={(e) => setData('reference', e.target.value)} placeholder="Optional reference" className="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-primary-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white" />
                                </div>
                            </div>
                        </div>

                        <div className="flex gap-4">
                            <button type="submit" disabled={processing} className="px-6 py-2 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 font-medium">
                                {processing ? 'Updating...' : 'Update Purchase Bill'}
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
