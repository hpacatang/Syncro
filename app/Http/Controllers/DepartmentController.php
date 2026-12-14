<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Department;
use App\Models\User;
use app\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
class DepartmentController extends Controller
{
    public function index(Request $request){
        $query = Department::orderBy('department_name');
        if ($request->filled('search')) {
            $search = $request->string('search')->trim()->toString();
            $query->where(function ($departmentQuery) use ($search) {
                $departmentQuery->where('department_name', 'like', "%{$search}%")
                    ->orWhere('department_short_name', 'like', "%{$search}%");
            });
        }

        $departments = $query->paginate(10)->withQueryString();
        return view('departments.index', compact('departments'));
    }

    public function create(){
        return view('departments.create', ['department' => new Department()]);
    }

    public function store(Request $request){
        $validated = $request->validate([
            'department_name' => 'required|string|max:255|unique:departments,department_name',
            'department_short_name' => 'nullable|string|max:50|unique:departments,department_short_name',
            'name' => ['required', 'string', 'min:3', 'max:100', Rule::unique('users', 'name')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => 'required|string|min:8|confirmed',
        ]);

        DB::transaction(function () use ($validated): void {
            $department = Department::create([
                'department_name' => $validated['department_name'],
                'department_short_name' => $validated['department_short_name'] ?? null,
            ]);

            User::create([
                'name' => $validated['name'],
                'profile_name' => $department->department_name,
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'department',
                'account_status' => 'approved',
                'department_id' => $department->id,
            ]);
        });

        return redirect()->route('departments.index')->with('success', 'Department created successfully!');
    }

    public function show(Department $department){
        return view('departments.show', compact('department'));
    }

    public function edit(Department $department){
        return view('departments.edit', compact('department'));
    }

    public function update(Request $request, Department $department){
        $validated = $request->validate([
            'department_name' => 'required|string|max:255|unique:departments,department_name,' . $department->id,
            'department_short_name' => 'nullable|string|max:50|unique:departments,department_short_name,' . $department->id,
        ]);

        $department->update($validated);

        // AuditLogService::logDepartmentUpdate($department);

        return redirect()->route('departments.index')->with('success', 'Department updated successfully!');
    }

    public function destroy(Department $department){
        if ($department->users()->exists() || $department->reviewedSubmissions()->exists()) {
            return redirect()->back()->with('error', 'A department with assigned users or submissions cannot be deleted.');
        }

        $department->delete();

        // AuditLogService::logDepartmentDeletion($department);

        return redirect()->route('departments.index')->with('success', 'Department deleted successfully!');
    }

    public function users(Department $department){
        $users = $department->users()->orderBy('name')->paginate(10);
        return view('departments.users', compact('department', 'users'));
    }

}
