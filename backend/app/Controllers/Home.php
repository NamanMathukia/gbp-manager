<?php

// Serves the backend root page. Application screens are routed by Angular.

namespace App\Controllers;

class Home extends BaseController
{
    public function index(): string
    {
        return view('welcome_message');
    }
}
