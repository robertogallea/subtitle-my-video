<?php

use App\Models\Video;
use Illuminate\Support\Facades\Schedule;

Schedule::command('model:prune', ['--model' => [Video::class]])->hourly();
