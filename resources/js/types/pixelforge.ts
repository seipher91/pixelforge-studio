export type TokenType =
    | 'input_text_tokens'
    | 'input_image_tokens'
    | 'output_tokens'
    | 'reasoning_tokens';

export type Pricing = {
    rates: Record<TokenType, string>;
    charactersPerTextToken: number;
    textTokenVarianceBasisPoints: number;
    tokensPerReferenceImage: number;
    outputTokens: Record<string, Record<string, number>>;
    reasoningTokens: Record<string, { min: number; max: number }>;
};

export type Option = {
    value: string;
    label: string;
};

export type GenerationStatus =
    | 'pending_submit'
    | 'submit_failed'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type Generation = {
    id: string;
    status: GenerationStatus;
    is_final: boolean;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimate_min_charge_pico: string;
    estimate_max_charge_pico: string;
    charged_pico: string | null;
    submit_attempts: number;
    last_submit_error: string | null;
    error_code: string | null;
    error_message: string | null;
    image_url: string | null;
    image_expired: boolean;
    image_url_expires_at: string | null;
    created_at: string;
    completed_at: string | null;
};

export type Paginated<T> = {
    data: T[];
    links: {
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        last_page: number;
        total: number;
    };
};
