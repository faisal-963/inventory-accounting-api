<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class JournalEntryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return JournalEntryResource::collection(
            JournalEntry::with('lines.account')->latest('entry_date')->latest('id')->paginate(25)
        );
    }

    public function show(JournalEntry $journalEntry): JournalEntryResource
    {
        return new JournalEntryResource($journalEntry->load('lines.account'));
    }
}
