export function describePlanError(error: string): {
    place: string | null;
    message: string;
};

export function fixRequestForAi(errors: string[], subject?: string): string;
