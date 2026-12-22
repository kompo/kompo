<?php

namespace Kompo\Tests\Feature\Authorization;

use Illuminate\Auth\Access\AuthorizationException;
use Kompo\Core\KompoInfo;
use Kompo\Exceptions\NotFoundKompoActionException;
use Kompo\Http\Requests\KompoFormRequest;
use Kompo\Tests\EnvironmentBoot;
use Kompo\Tests\Models\Obj;

class SubmitAuthorizationTest extends EnvironmentBoot
{
    /** @test */
    public function submit_is_unauthorized_for_eloquent_forms()
    {
        $this->assert_unauthorized_submit(_SubmitUnauthorizedEloquentForm::boot());
    }

    /** @test */
    public function submit_is_unauthorized_for_handle_forms()
    {
        $this->assert_unauthorized_submit(_SubmitUnauthorizedHandleForm::boot());
    }

    /** @test */
    public function submit_cannot_be_handled_for_traditional_forms()
    {
        $this->expectException(NotFoundKompoActionException::class);

        $this->withoutExceptionHandling()->submit(_SubmitUnauthorizedSubmitToForm::boot());
    }

    /** @test */
    public function submit_unauthorized_in_controller_for_traditional_forms()
    {
        \Route::post('submit-route', function (KompoFormRequest $request) {});

        $this->expectException(AuthorizationException::class);

        $this->withoutExceptionHandling()->withHeaders(
            KompoInfo::arrayFromElement(_SubmitUnauthorizedSubmitToForm::boot())
        )->post('submit-route');
    }

    /** @test */
    public function eloquent_submit_is_unauthorized_for_forms_with_a_handle_method()
    {
        $this->kompoAction(_HandleWithModelForm::boot(), 'eloquent-submit', ['title' => 'forged'])->assertStatus(403);

        $this->assertSame(0, Obj::count());
    }

    /** @test */
    public function handle_submit_still_runs_for_forms_with_a_model()
    {
        $response = $this->submit(_HandleWithModelForm::boot(), ['title' => 'title'])->assertStatus(200);

        $this->assertSame('handled', $response->getContent());
        $this->assertSame(0, Obj::count());
    }

    /** @test */
    public function handle_method_can_save_its_own_model()
    {
        $this->submit(_HandleSavesModelForm::boot(), ['title' => 'title'])->assertSuccessful();

        $this->assertSame(1, Obj::where('title', 'title')->count());
    }

    /** @test */
    public function eloquent_submit_can_nest_and_return_forms_with_a_handle_method()
    {
        $this->submit(_EloquentThenHandleForm::boot(), ['title' => 'title'])->assertSuccessful();

        $this->assertSame(1, Obj::where('title', 'title')->count());
    }

    /** ------------------ PRIVATE --------------------------- */
    private function assert_unauthorized_submit($objClass)
    {
        $this->expectException(AuthorizationException::class);

        $this->withoutExceptionHandling()->submit($objClass);
    }
}
