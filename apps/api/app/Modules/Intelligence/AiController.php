<?php

namespace App\Modules\Intelligence;

use App\AI\Agents\Companion;
use App\Shared\ApiController;
use Illuminate\Http\Request;

class AiController extends ApiController
{
    public function __construct(private Companion $companion, private ProposalService $proposals) {}

    public function conversations()
    {
        return $this->ok(Conversation::ownedBy($this->user())->latest('updated_at')->limit(50)->get());
    }

    public function messages(Conversation $conversation)
    {
        return $this->ok($conversation->messages()->with('proposals')->get(), ['conversation' => $conversation]);
    }

    public function destroyConversation(Conversation $conversation)
    {
        $conversation->delete();

        return $this->noContent();
    }

    /** Continues a conversation, or starts one when none is given. */
    public function send(Request $request, ?Conversation $conversation = null)
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:4000']]);
        $reply = $this->companion->reply($this->user(), $conversation?->exists ? $conversation : null, $data['content']);

        return $this->created($reply->load('proposals'));
    }

    public function briefing(Request $request)
    {
        return $this->ok($this->companion->briefing($this->user(), $request->isMethod('POST')));
    }

    public function pending()
    {
        return $this->ok(Proposal::ownedBy($this->user())->where('status', 'pending')->latest()->limit(100)->get());
    }

    public function approve(Request $request, Proposal $proposal)
    {
        $data = $request->validate(['payload' => ['sometimes', 'array']]);

        return $this->ok($this->proposals->approve($proposal, $data['payload'] ?? null));
    }

    public function reject(Proposal $proposal)
    {
        return $this->ok($this->proposals->reject($proposal));
    }
}
