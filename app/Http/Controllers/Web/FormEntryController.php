<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\MasterController;
use Illuminate\Http\Request;
use App\Services\FormService;
use App\Services\SurahService;
use App\Services\UserService;
use App\Services\EntryHeaderService;
use App\Services\EntryDetailService;
use App\Services\LocationService;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class FormEntryController extends MasterController
{
    protected $formService, $surahService, $userService, $entryHeaderService, $entryDetailService, $locationService;


    // Inject multiple services through the constructor
    public function __construct(FormService $formService, SurahService $surahService, UserService $userService, EntryHeaderService $entryHeaderService, EntryDetailService $entryDetailService, LocationService $locationService)
    {
        parent::__construct();
        $this->formService = $formService;
        $this->surahService = $surahService;
        $this->userService = $userService;
        $this->entryHeaderService = $entryHeaderService;
        $this->entryDetailService = $entryDetailService;
        $this->locationService = $locationService;
    }

    public function create($formCode)
    {
        abort_unless(Auth::user()->can('evaluation-create'), 403);

        $func = function () use ($formCode) {
            $formData = $this->formService->getFormData($formCode);
            $breadcrumbs = ['Form Entry', 'Create', $formData['name']];
            $surahs = $this->surahService->getAllSurahForSelect();
            $pageTitle = $formData['name'];
            $users = $this->userService->getAllUserForSelect();
            $locations = $this->locationService->getAllLocationForSelect();
            // Determine if multiple locations exist. If more than 1 then true, otherwise false.
            $multiLocation = (is_countable($locations) ? count($locations) : 0) > 1;
            $this->data = compact('breadcrumbs', 'pageTitle', 'formCode', 'formData', 'surahs', 'users', 'locations', 'multiLocation');
        };

        return $this->callFunction($func, view('form.entry.create'));
    }

    public function store(Request $request, $formCode)
    {
        abort_unless(Auth::user()->can('evaluation-create'), 403);

        $func = function () use ($request, $formCode) {
            // form_id selalu diambil dari formCode di URL, bukan dari input client
            $form = $this->formService->getForm($formCode);

            $validated = $request->validate([
                'user_id' => 'required|integer|exists:users,id',
                'surah_id' => 'required|integer|exists:surahs,id',
                'page' => 'required|integer|min:1',
                'verse_start' => 'required|integer|min:1',
                'verse_end' => 'required|integer|min:1',
                'entry_date' => 'required|date',
                'counts' => 'required|array',
                'counts.*' => 'integer|min:0',
                'notes' => 'nullable|string',
                'kelas' => 'nullable|string|in:tamhidi1,tamhidi2,idadi,tajwidi',
                'nilai' => 'nullable|string|in:lulus,tidak_lulus',
            ]);

            // Peserta harus berada di lokasi yang sama dengan penguji
            $allowedUserIds = $this->userService->getAllUserForSelect()->pluck('id')->all();
            if (!in_array((int) $validated['user_id'], $allowedUserIds, true)) {
                throw ValidationException::withMessages([
                    'user_id' => ['Peserta tidak ditemukan di lokasi Anda.'],
                ]);
            }

            // Setiap butir penilaian harus milik form ini
            $questionIds = $this->formService->getQuestionIds($form);
            $invalidQuestionIds = array_diff(array_map('intval', array_keys($validated['counts'])), $questionIds);
            if (!empty($invalidQuestionIds)) {
                throw ValidationException::withMessages([
                    'counts' => ['Butir penilaian tidak sesuai dengan form.'],
                ]);
            }

            $entryCode = Carbon::now()->format('YmdHisv');

            $headerData = [
                'form_id' => $form->id,
                'user_id' => $validated['user_id'],
                'surah_id' => $validated['surah_id'],
                'page' => $validated['page'],
                'verse_start' => $validated['verse_start'],
                'verse_end' => $validated['verse_end'],
                'entry_date' => $validated['entry_date'],
                'notes' => $validated['notes'] ?? null,
                'approver_id' => Auth::id(), // user login = penguji
                'entry_code' => $entryCode,
                'metadata' => [
                    'kelas' => $validated['kelas'] ?? null,
                    'nilai' => $validated['nilai'] ?? null,
                ],
            ];

            $entryHeader = $this->entryHeaderService->createEntryHeader($headerData);

            foreach ($validated['counts'] as $questionId => $value) {
                $this->entryDetailService->createEntryDetail([
                    'entry_header_id' => $entryHeader->id,
                    'question_id' => $questionId,
                    'string_value' => (string) $value,
                    'entry_code' => $entryCode,
                ]);
            }

            $redirect = route('forms.create', $form->form_code);
            $this->data = compact('redirect');
            $this->messages = [$form->name . ' berhasil ditambahkan!'];
        };

        return $this->callFunction($func);
    }
}
