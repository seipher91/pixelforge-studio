<?php

namespace App\Http\Controllers;

use App\Actions\StartGeneration;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest()->paginate(12);

        return Inertia::render('generations/Index', [
            'generations' => GenerationResource::collection($generations),
        ]);
    }

    public function create(PixelforgeClient $pixelforge): Response
    {
        return Inertia::render('generations/Create', [
            // Null when Pixelforge is unreachable: the page explains and disables submitting.
            'pricing' => rescue(fn () => $pixelforge->pricing()->toArray()),
            'markupPercent' => config()->integer('pixelforge.markup_percent'),
            'sizes' => collect(ImageSize::cases())->map(fn (ImageSize $size) => ['value' => $size->value, 'label' => $size->label()]),
            'qualities' => collect(ImageQuality::cases())->map(fn (ImageQuality $quality) => ['value' => $quality->value, 'label' => $quality->label()]),
            'maxPromptLength' => StoreGenerationRequest::MAX_PROMPT_LENGTH,
            'maxReferenceImages' => StoreGenerationRequest::MAX_REFERENCE_IMAGES,
        ]);
    }

    public function store(StoreGenerationRequest $request, StartGeneration $startGeneration): RedirectResponse
    {
        $startGeneration->handle(
            $request->user(),
            prompt: $request->string('prompt')->toString(),
            size: ImageSize::from($request->string('size')->toString()),
            quality: ImageQuality::from($request->string('quality')->toString()),
            referenceImages: $request->referenceImages(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Generation submitted. It will appear here as soon as Pixelforge picks it up.')]);

        return to_route('generations.index');
    }
}
