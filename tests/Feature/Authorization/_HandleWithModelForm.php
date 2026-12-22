<?php

namespace Kompo\Tests\Feature\Authorization;

use Kompo\Form;
use Kompo\Input;
use Kompo\Tests\Models\Obj;

class _HandleWithModelForm extends Form
{
    public $model = Obj::class;

    public function handle()
    {
        return 'handled';
    }

    public function render()
    {
        return [
            Input::form('Title')->name('title'),
        ];
    }
}
