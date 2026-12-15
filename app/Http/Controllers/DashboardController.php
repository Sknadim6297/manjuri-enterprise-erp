<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\Customer;
use App\Models\ActivityLog;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $yesterday = Carbon::yesterday();
        
        // Get today's revenue from non-cancelled invoices
        $todayRevenue = Invoice::whereDate('invoice_date', $today)
            ->where('payment_status', '!=', 'cancelled')
            ->sum('total');
        
        // Get yesterday's revenue for comparison
        $yesterdayRevenue = Invoice::whereDate('invoice_date', $yesterday)
            ->where('payment_status', '!=', 'cancelled')
            ->sum('total');
        
        // Calculate revenue percentage change
        $revenueChange = 0;
        if ($yesterdayRevenue > 0) {
            $revenueChange = round(((($todayRevenue - $yesterdayRevenue) / $yesterdayRevenue) * 100), 1);
        } elseif ($todayRevenue > 0) {
            $revenueChange = 100;
        }
        
        // Today's sales invoices (construction services metric removed from dashboard)
        $todaySalesCount = Invoice::whereDate('invoice_date', $today)
            ->where('payment_status', '!=', 'cancelled')
            ->count();

        $yesterdaySalesCount = Invoice::whereDate('invoice_date', $yesterday)
            ->where('payment_status', '!=', 'cancelled')
            ->count();
        $salesChange = $todaySalesCount - $yesterdaySalesCount;
        
        // Get today's purchase bills from PO Date (business date)
        $todayPurchasesCount = PurchaseBill::whereDate('po_date', $today)
            ->where('status', '!=', 'cancelled')
            ->count();
        
        // Get yesterday's purchases for comparison
        $yesterdayPurchasesCount = PurchaseBill::whereDate('po_date', $yesterday)
            ->where('status', '!=', 'cancelled')
            ->count();
        $purchasesChange = $todayPurchasesCount - $yesterdayPurchasesCount;
        
        // Get total customers
        $totalCustomers = Customer::count();
        
        // Get new customers today
        $newCustomersToday = Customer::whereDate('created_at', $today)->count();
        
        // Get recent activities
        $recentActivities = ActivityLog::with(['subject', 'causer'])
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(function ($activity) {
                $detail = $this->getActivityDetail($activity);
                return [
                    'id' => $activity->id,
                    'action' => ucfirst((string) ($activity->event ?: 'activity')),
                    'detail' => $detail,
                    'time' => $activity->created_at->diffForHumans(),
                    'type' => $this->getActivityType($activity),
                ];
            });
        
        // If no activities, provide empty array
        if ($recentActivities->isEmpty()) {
            $recentActivities = collect();
        }
        
        return Inertia::render('Dashboard', [
            'todayRevenue' => $todayRevenue,
            'revenueChange' => $revenueChange,
            'todaySales' => $todaySalesCount,
            'salesChange' => $salesChange,
            // Legacy keys kept empty so old frontend builds do not break mid-deploy
            'todayServices' => 0,
            'servicesChange' => 0,
            'todayPurchases' => $todayPurchasesCount,
            'purchasesChange' => $purchasesChange,
            'totalCustomers' => $totalCustomers,
            'customersChange' => $newCustomersToday,
            'recentActivities' => $recentActivities,
        ]);
    }
    
    private function getActivityType(ActivityLog $activity)
    {
        $event = strtolower((string) ($activity->event ?? ''));
        $logName = strtolower((string) ($activity->log_name ?? ''));

        if ($event === 'login' || $event === 'logout') {
            return $event;
        }

        if (str_contains($logName, 'invoice')) {
            return 'invoice';
        }

        if (str_contains($logName, 'purchase')) {
            return 'purchase';
        }

        if (str_contains($logName, 'customer')) {
            return 'customer';
        }

        if (str_contains($event, 'payment')) {
            return 'payment';
        }

        if ($event === 'updated') {
            return 'update';
        }

        return 'create';
    }
    
    private function getActivityDetail($activity)
    {
        if (!empty($activity->description)) {
            return $activity->description;
        }

        $subject = $activity->subject;
        
        if ($activity->log_name === 'invoice') {
            $amount = $subject->total ?? 0;
            $invoiceNumber = $subject->invoice_number ?? 'N/A';
            return "Invoice " . $invoiceNumber . " - ₹" . number_format($amount, 2);
        }
        
        if ($activity->log_name === 'service') {
            $name = $subject->name ?? 'N/A';
            return "Service: " . $name;
        }
        
        if ($activity->log_name === 'customer') {
            $name = $subject->name ?? 'N/A';
            return "Customer: " . $name;
        }
        
        if ($activity->log_name === 'purchase') {
            $amount = $subject->total ?? 0;
            $poNumber = $subject->po_number ?? 'N/A';
            return "Purchase Bill " . $poNumber . " - ₹" . number_format($amount, 2);
        }
        
        return $activity->description ?? 'Activity recorded';
    }
}
