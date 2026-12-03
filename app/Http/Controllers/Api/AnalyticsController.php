<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;
use App\Support\AnalyticsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /**
     * Display aggregated laundry system metrics and trend data for the staff and admin home pages.
     * Cached for 5 minutes (300 seconds) to ensure high performance.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isStaffOrAdmin()) {
            abort(403, 'Only staff or administrators may see the laundry summary.');
        }

        if ($request->boolean('refresh')) {
            AnalyticsCache::forget();
        }

        // Cleared automatically whenever a booking or machine changes (see AnalyticsCache::forget callers).
        $analytics = Cache::remember(AnalyticsCache::KEY, AnalyticsCache::TTL_SECONDS, function () {
            // 1. Core Summary Metrics
            $totalBookings = Booking::count();
            $totalMachines = Machine::count();
            $availableMachines = Machine::where('status', 'available')->count();
            $totalStudents = User::where('role', 'student')->count();
            $totalRevenue = (float) Booking::whereIn('bookings.status', ['confirmed', 'completed'])
                ->join('machines', 'bookings.machine_id', '=', 'machines.id')
                ->sum('machines.price');

            // 2. Machine Operational Status Breakdown
            $machineStatuses = Machine::query()
                ->select('status', DB::raw('count(*) as count'))
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray();

            // 3. Machine Type Distribution (Washer vs Dryer)
            $typeDistribution = Booking::query()
                ->join('machines', 'bookings.machine_id', '=', 'machines.id')
                ->select('machines.machine_type', DB::raw('count(*) as count'))
                ->groupBy('machines.machine_type')
                ->pluck('count', 'machines.machine_type')
                ->toArray();

            // 4. Booking Status Distribution
            $bookingStatuses = Booking::query()
                ->select('status', DB::raw('count(*) as count'))
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray();

            // 5. Daily Booking Volume Trend (Last 7 Days)
            $dailyTrend = [];
            for ($i = 6; $i >= 0; $i--) {
                $date = now()->subDays($i)->toDateString();
                $count = Booking::whereDate('booking_date', $date)->count();
                $dailyTrend[] = [
                    'date' => $date,
                    'count' => $count,
                ];
            }

            // 6. Utilization Rate (percentage of machines in use or reserved today)
            $activeTodayCount = Booking::whereDate('booking_date', now()->toDateString())
                ->whereIn('status', ['confirmed', 'in_progress'])
                ->distinct('machine_id')
                ->count('machine_id');

            $utilizationRate = $totalMachines > 0
                ? round(($activeTodayCount / $totalMachines) * 100, 1)
                : 0.0;

            return [
                // Flat top-level keys for easy frontend consumption
                'total_bookings' => $totalBookings,
                'total_machines' => $totalMachines,
                'machines_total' => $totalMachines,
                'machines_available' => $availableMachines,
                'machines_in_use' => $machineStatuses['in_use'] ?? 0,
                'machines_maintenance' => $machineStatuses['maintenance'] ?? 0,
                'total_students' => $totalStudents,
                'total_revenue' => $totalRevenue,
                'utilization_rate' => $utilizationRate,
                // Booking status breakdown
                'confirmed' => $bookingStatuses['confirmed'] ?? 0,
                'completed' => $bookingStatuses['completed'] ?? 0,
                'cancelled' => $bookingStatuses['cancelled'] ?? 0,
                'in_progress' => $bookingStatuses['in_progress'] ?? 0,
                'no_show' => $bookingStatuses['no_show'] ?? 0,
                'cancelled_by_system' => $bookingStatuses['cancelled_by_system'] ?? 0,
                // Structured keys expected by AnalyticsApiTest
                'summary' => [
                    'total_bookings' => $totalBookings,
                    'total_machines' => $totalMachines,
                    'available_machines' => $availableMachines,
                    'total_students' => $totalStudents,
                    'estimated_revenue' => $totalRevenue,
                    'utilization_rate_percentage' => $utilizationRate,
                ],
                'machine_status_breakdown' => [
                    'available' => $machineStatuses['available'] ?? 0,
                    'in_use' => $machineStatuses['in_use'] ?? 0,
                    'maintenance' => $machineStatuses['maintenance'] ?? 0,
                ],
                'machine_type_demand' => [
                    'washer' => $typeDistribution['washer'] ?? 0,
                    'dryer' => $typeDistribution['dryer'] ?? 0,
                ],
                'booking_status_distribution' => $bookingStatuses,
                // Daily trend — keyed as bookings_by_day for frontend charts and daily_trend for tests
                'bookings_by_day' => $dailyTrend,
                'daily_trend' => $dailyTrend,
                'generated_at' => now()->toIso8601String(),
            ];
        });

        return response()->json([
            'data' => $analytics,
        ]);
    }
}
