<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\School;
use App\Models\UserActivityLog;
use Illuminate\Http\Request;

class LandingPageController extends Controller
{
    /**
     * Display the landing page for the active school
     */
    public function index(Request $request)
    {
        // Get active school with cached query
        $school = School::getActiveLandingSchool();

        // If no active school, create a default object to prevent null errors in the view
        if (!$school) {
            $school = new School([
                'name' => config('app.name', 'LMS'),
                'meta_title' => config('app.name', 'LMS'),
                'meta_description' => 'Learning Management System',
                'contact_phone' => '',
                'contact_email' => '',
                'contact_address' => '',
            ]);
        }

        // Load published courses from instructors belonging to this school
        if ($school->exists) {
            $query = \App\Models\Course::whereHas('instructor', function ($q) use ($school) {
                $q->where('school_id', $school->id);
            })->where('status', 'published');

            if ($request->filled('name')) {
                $nameSearch = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('name'));
                $query->where('title', 'like', '%' . $nameSearch . '%');
            }

            if ($request->filled('category')) {
                $categorySearch = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('category'));
                $query->where(function ($q) use ($categorySearch) {
                    $q->where('title', 'like', '%' . $categorySearch . '%')
                      ->orWhere('description', 'like', '%' . $categorySearch . '%');
                });
            }

            if ($request->filled('degree')) {
                $degreeSearch = str_replace(['%', '_'], ['\\%', '\\_'], $request->input('degree'));
                $query->where(function ($q) use ($degreeSearch) {
                    $q->where('title', 'like', '%' . $degreeSearch . '%')
                      ->orWhere('description', 'like', '%' . $degreeSearch . '%');
                });
            }

            $school->setRelation('courses', $query->with('instructor')
                ->latest()
                ->limit(6)
                ->get());
        } else {
            $school->setRelation('courses', collect());
        }

        // Load upcoming published exams for the "MAPEL Ujian" section.
        //
        // Tenant scoping is intentionally pragmatic. An exam qualifies when it is
        // published AND owns a valid course AND is attributable to the active school
        // through either the course instructor or the exam creator. Instructors whose
        // own `school_id` is missing (incomplete legacy data, admin-created courses) are
        // kept so their exams do not silently disappear from the landing page. When
        // there is no active school (fallback School instance), every published exam
        // with a valid course is shown.
        $upcomingExams = Exam::query()
            ->published()
            ->whereHas('course')
            ->when($school->exists, function ($query) use ($school) {
                $query->where(function ($scope) use ($school) {
                    $scope->whereHas('course.instructor', fn ($instructor) => $instructor->where('school_id', $school->id))
                        ->orWhereHas('creator', fn ($creator) => $creator->where('school_id', $school->id))
                        ->orWhereHas('course.instructor', fn ($instructor) => $instructor->whereNull('school_id'));
                });
            })
            ->with(['course:id,title', 'creator:id,name'])
            ->withCount('questions')
            ->orderByRaw('COALESCE(start_time, created_at) ASC')
            ->limit(6)
            ->get();

        // Track visit (non-blocking)
        $this->trackVisit($request, $school->exists ? $school : null);

        // Return view with school and exam data
        return view('landing', compact('school', 'upcomingExams'));
    }

    /**
     * Track landing page visit for analytics
     * Only logs for authenticated users (UserActivityLog requires user_id)
     */
    protected function trackVisit(Request $request, ?School $school): void
    {
        // Only track authenticated users - guest visits are not logged
        // to avoid foreign key constraint issues with user_id
        if (!auth()->check()) {
            return;
        }

        try {
            UserActivityLog::create([
                'user_id' => auth()->id(),
                'activity_type' => 'page_view',
                'activity_name' => 'viewed_landing_page',
                'description' => 'Visited landing page for ' . ($school?->name ?? 'unknown school'),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'metadata' => [
                    'referer' => $request->header('referer'),
                    'school_id' => $school?->id,
                    'school_name' => $school?->name,
                ],
            ]);
        } catch (\Exception $e) {
            // Silently fail - don't break page load for analytics
            logger()->error('Failed to track landing page visit', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
