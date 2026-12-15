type Translate = (key: string) => string;

export type FailureQuestionValidationData = {
    field_type: string;
    sort_order: number | null;
    question_en: string;
    question_my: string;
    question_zh: string;
    options: { en: string; my: string; zh: string }[] | null;
};

export type FailureQuestionValidationErrors = Partial<
    Record<'field_type' | 'question_en' | 'question_my' | 'question_zh' | 'options' | string, string>
>;

export function validateFailureQuestionField(
    field: 'field_type' | 'sort_order' | 'question_en' | 'question_my' | 'question_zh',
    data: FailureQuestionValidationData,
    t: Translate,
): string | undefined {
    if (field === 'field_type') {
        return ['text', 'select'].includes(data.field_type)
            ? undefined
            : t('failure_questions.validation.field_type_required');
    }

    if (field === 'sort_order') {
        return data.sort_order === null ||
            (Number.isSafeInteger(data.sort_order) && data.sort_order >= 0 && data.sort_order <= 2147483647)
            ? undefined
            : t('failure_questions.validation.sort_order_invalid');
    }

    const value = data[field].trim();
    if (value === '') {
        return t(`failure_questions.validation.${field}_required`);
    }
    if (value.length > 255) {
        return t(`failure_questions.validation.${field}_max`);
    }

    return undefined;
}

export function validateFailureQuestionOption(
    option: { en: string; my: string; zh: string },
    language: 'en' | 'my' | 'zh',
    t: Translate,
): string | undefined {
    const value = option[language].trim();
    if (value === '') {
        return t(`failure_questions.validation.option_${language}_required`);
    }
    if (value.length > 150) {
        return t(`failure_questions.validation.option_${language}_max`);
    }

    return undefined;
}

export function validateFailureQuestion(
    data: FailureQuestionValidationData,
    t: Translate,
): FailureQuestionValidationErrors {
    const errors: FailureQuestionValidationErrors = {};

    for (const field of ['field_type', 'sort_order', 'question_en', 'question_my', 'question_zh'] as const) {
        const message = validateFailureQuestionField(field, data, t);
        if (message) errors[field] = message;
    }

    if (data.field_type === 'select') {
        if (!data.options?.length) {
            errors.options = t('failure_questions.validation.options_required');
        } else {
            data.options.forEach((option, index) => {
                for (const language of ['en', 'my', 'zh'] as const) {
                    const message = validateFailureQuestionOption(option, language, t);
                    if (message) {
                        errors[`options.${index}.${language}`] = message;
                    }
                }
            });
        }
    }

    return errors;
}
