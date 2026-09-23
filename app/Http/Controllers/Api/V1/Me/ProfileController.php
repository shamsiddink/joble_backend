<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\ProfileResource;
use App\Models\CandidateProfile;
use App\Models\City;
use App\Models\Skill;
use App\Models\User;
use App\Services\FileStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request): ProfileResource
    {
        return $this->resource($request->user());
    }

    public function update(UpdateProfileRequest $request): ProfileResource
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            $user->update(Arr::only($data, ['full_name', 'phone', 'locale']));

            $profileData = Arr::only($data, [
                'headline', 'experience_level', 'desired_salary', 'desired_currency', 'open_to_remote', 'about', 'links',
            ]);
            if (array_key_exists('city', $data)) {
                $profileData['city_id'] = $data['city'] ? City::where('slug', $data['city'])->value('id') : null;
            }
            if (isset($profileData['desired_currency'])) {
                $profileData['desired_currency'] = strtoupper($profileData['desired_currency']);
            }
            CandidateProfile::updateOrCreate(['user_id' => $user->id], $profileData);

            if (array_key_exists('skills', $data)) {
                $ids = Skill::whereIn('slug', Arr::pluck($data['skills'], 'slug'))->pluck('id', 'slug');
                $user->skills()->sync(collect($data['skills'])->mapWithKeys(fn ($s) => [
                    $ids[$s['slug']] => ['level' => $s['level'] ?? 3],
                ])->all());
            }
        });

        return $this->resource($user->refresh());
    }

    public function uploadCv(Request $request, FileStorage $files): ProfileResource
    {
        $request->validate([
            'cv' => ['required', 'file', 'mimes:'.implode(',', config('jobflow.cv_mimes')), 'max:'.config('jobflow.cv_max_kb')],
        ]);
        $user = $request->user();
        $file = $files->store($request->file('cv'), $user, 'cv');

        CandidateProfile::updateOrCreate(['user_id' => $user->id], ['cv_file_id' => $file->id]);

        return $this->resource($user);
    }

    private function resource(User $user): ProfileResource
    {
        $profile = CandidateProfile::firstOrNew(['user_id' => $user->id], ['open_to_remote' => true, 'links' => []]);
        $profile->setRelation('user', $user->load('skills'));
        $profile->load('city', 'cv');

        return new ProfileResource($profile);
    }
}
