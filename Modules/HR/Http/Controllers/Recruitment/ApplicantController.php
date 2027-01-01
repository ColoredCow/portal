<?php

namespace Modules\HR\Http\Controllers\Recruitment;

use App\Imports\ApplicationImport;
use App\Models\Setting;
use App\Rules\UploadedFileType;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\HR\Contracts\ApplicationServiceContract;
use Modules\HR\Entities\Applicant;
use Modules\HR\Entities\ApplicantMeta;
use Modules\HR\Entities\Application;
use Modules\HR\Entities\Job;
use Modules\HR\Events\Recruitment\ApplicantEmailVerified;
use Modules\HR\Http\Requests\ApplicantMetaRequest;
use Modules\HR\Http\Requests\Recruitment\ApplicantRequest;
use Modules\HR\Services\ApplicantService;
use Modules\User\Entities\User;

class ApplicantController extends Controller
{
    use AuthorizesRequests;

    protected $service;
    protected $applicantService;

    public function __construct(ApplicationServiceContract $service, ApplicantService $applicantService)
    {
        $this->service = $service;
        $this->applicantService = $applicantService;
        $this->authorizeResource(Applicant::class, null, [
            'except' => ['store', 'show', 'create'],
        ]);
        $this->middleware('can:hr_recruitment_applications.create')->only(['create', 'importExcel']);
        $this->middleware('permission:hr_recruitment_applications.update|hr_volunteers_applications.update')->only(['updateUniversity']);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $hrJobs = Job::whereIn('type', ['job', 'internship'])->orderBy('title')->get();

        $verifyMail = Setting::where('module', 'hr')->get()->keyBy('setting_key');

        return view('hr.application.create', ['hrJobs' => $hrJobs], ['verifyMail' => $verifyMail]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param ApplicantRequest $request
     */
    public function store(ApplicantRequest $request)
    {
        $validated = $request->validated();
        $job = Job::where('opportunity_id', $validated['opportunity_id'])->first();

        if (! $job) {
            Log::warning('Applicant submission could not be matched to a job: no hr_jobs row found for the given opportunity_id.', [
                'opportunity_id' => $validated['opportunity_id'] ?? null,
            ]);

            $message = 'We could not match your application to an open position. Please try again later or contact us.';

            // The website hits this as an API route (api/hr/applicants) and consumes JSON;
            // the portal's own browser form posts to the web route and expects a redirect.
            if ($request->is('api/*')) {
                return response()->json(['message' => $message], 422);
            }

            return redirect()->back()->withInput()->withErrors(['opportunity_id' => $message]);
        }

        $this->service->saveApplication($validated, $job->title);

        return redirect(route('applications.job.index'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param Request $request
     */
    public function importExcel(Request $request)
    {
        $request->validate([
            'excel_file' => ['required', 'file', new UploadedFileType(UploadedFileType::SPREADSHEETS), 'max:10240'],
        ]);
        $job = Job::find($request->job_id);
        Excel::import(new ApplicationImport($job), request()->file('excel_file'));

        return redirect(route('applications.job.index'));
    }

    /**
     * To update applicant university.
     *
     * @param Applicant $applicant
     */
    public function updateUniversity(Applicant $applicant)
    {
        $status = $applicant->update([
            'hr_university_id' => request()->university_id,
        ]);

        return response()->json([
            'status' => $status,
        ]);
    }

    public function show($applicationId)
    {
        $application = Application::findOrFail($applicationId);
        $this->authorize('view', $application);
        $interviewers = User::interviewers()->orderBy('name')->get();

        return view('hr.application.details', ['application' => $application, 'applicant' => $application->applicant, 'applicationRound' => $application->applicationRounds, 'interviewers' => $interviewers, 'timeline' => $application->applicant->timeline(), 'applicationFormDetails' => $application->applicationMeta()->formData()->first()]);
    }

    public function applicantEmailVerification($applicantEmail, $applicationId)
    {
        $application = Application::find($applicationId);
        $application->update(['is_verified' => true]);
        event(new ApplicantEmailVerified($application));

        return view('hr.application.verification')->with(['application' => $application, 'email' => decrypt($applicantEmail)]);
    }

    public function viewForm($id, $email)
    {
        $this->findApplicantFromLink($id, $email);
        $hrApplicantEmail = $email;
        $hrApplicantId = $id;
        $applicant = ApplicantMeta::where('hr_applicant_id', $id)->get()->keyBy('key');

        return view('hr.application.approved-applicants-details')->with(['hrApplicantId' => $hrApplicantId, 'hrApplicantEmail' => $hrApplicantEmail, 'applicant' => $applicant]);
    }

    public function storeApprovedApplicantDetails(ApplicantMetaRequest $request)
    {
        $hrApplicantId = $request->get('hr_applicant_id');
        $hrApplicantEmail = $request->get('hr_applicant_email');
        $this->findApplicantFromLink($hrApplicantId, $hrApplicantEmail);
        $this->applicantService->storeApplicantOnboardingDetails($request);

        return redirect()->route('hr.applicant.applicant-onboarding-form', [$hrApplicantId, $hrApplicantEmail]);
    }

    public function formSubmit($id, $email)
    {
        $this->findApplicantFromLink($id, $email);
        $hrApplicantId = $id;
        $hrApplicantEmail = $email;

        return view('hr.application.details-submitted')->with(['hrApplicantId'=>$hrApplicantId, 'hrApplicantEmail'=> $hrApplicantEmail]);
    }

    public function showOnboardingFormDetails($id, $email = null)
    {
        $applicant = $this->findApplicantForDetails($id, $email);
        $applicantMeta = ApplicantMeta::where('hr_applicant_id', $applicant->id)->get()->keyBy('key');
        abort_if($applicantMeta->isEmpty(), 404);

        return view('hr.application.verify-details', ['applicantMeta'=> $applicantMeta, 'applicant'=> [$applicant], 'hrApplicantEmail' => $email]);
    }

    public function showOnboardingDocument($id, $document, $email = null)
    {
        $applicant = $this->findApplicantForDetails($id, $email);
        $path = $this->applicantService->getOnboardingDocumentPath($applicant->id, $document);
        abort_unless($path, 404);

        $response = response()->file($path);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Joiners open their details from their link. HR signs in and needs no link.
     */
    private function findApplicantForDetails($id, $encryptedEmail): Applicant
    {
        if ($encryptedEmail !== null) {
            return $this->findApplicantFromLink($id, $encryptedEmail);
        }

        $user = auth()->user();
        if (! $user) {
            throw new AuthenticationException();
        }
        abort_unless($user->hasAnyRole(['super-admin', 'admin', 'hr-manager']), 403);

        return Applicant::findOrFail($id);
    }

    /**
     * New joiners have no account. The link we email them carries their encrypted email,
     * so only a link made for this applicant may open their pages.
     */
    private function findApplicantFromLink($id, $encryptedEmail): Applicant
    {
        try {
            $email = decrypt((string) $encryptedEmail);
        } catch (DecryptException $e) {
            abort(403);
        }

        $applicant = Applicant::find($id);
        abort_unless($applicant && $applicant->email === $email, 403);

        return $applicant;
    }
}
