<?php

namespace Kompo\Tests\Feature\Authorization;

use Kompo\Form;
use Kompo\Input;
use Kompo\Tests\Models\Obj;

class _EloquentThenHandleForm extends Form
{
    public $model = Obj::class;

    public function response()
    {
        return new _HandleWithModelForm();
    }

    public function render()
    {
        return [
            Input::form('Title')->name('title'),
            new _HandleWithModelForm(),
        ];
    }
}
