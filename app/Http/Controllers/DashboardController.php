<?php

namespace App\Http\Controllers;

use App\Services\DashboardStats;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        [$filters, $facilities, $validator] = $this->statFilters($request, ['from', 'to', 'facility', 'department', 'gender', 'age_group']);

        return view('dashboard', (new DashboardStats($filters, $request->user()))->all() + [
            'filters' => $filters,
            'facilities' => $facilities,
            'departments' => $this->departmentNames($request),
            'orgWide' => $request->user()->facilityLimit() === null,
        ])->withErrors($validator);
    }
}
