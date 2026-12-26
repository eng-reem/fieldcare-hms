<?php

// Arabic validation messages for the rules used in this application.
// Anything not listed falls back to English.
return [
    'accepted' => 'يجب الموافقة على :attribute.',
    'after_or_equal' => 'يجب أن يكون :attribute مساوياً لـ :date أو بعده.',
    'before_or_equal' => 'يجب أن يكون :attribute مساوياً لـ :date أو قبله.',
    'between' => ['numeric' => 'يجب أن يكون :attribute بين :min و :max.', 'string' => 'يجب أن يكون طول :attribute بين :min و :max حرفاً.'],
    'boolean' => 'قيمة :attribute يجب أن تكون نعم أو لا.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'date' => ':attribute ليس تاريخاً صحيحاً.',
    'digits' => 'يجب أن يتكون :attribute من :digits أرقام.',
    'email' => 'يجب أن يكون :attribute بريداً إلكترونياً صحيحاً.',
    'exists' => 'قيمة :attribute غير موجودة.',
    'file' => 'يجب أن يكون :attribute ملفاً.',
    'in' => 'قيمة :attribute غير مقبولة.',
    'integer' => 'يجب أن يكون :attribute رقماً صحيحاً.',
    'lte' => ['numeric' => 'يجب ألا يتجاوز :attribute :value.'],
    'max' => ['numeric' => 'يجب ألا يتجاوز :attribute :max.', 'string' => 'يجب ألا يتجاوز :attribute :max حرفاً.', 'file' => 'يجب ألا يتجاوز حجم :attribute :max كيلوبايت.'],
    'mimes' => 'يجب أن يكون :attribute ملفاً من نوع: :values.',
    'min' => ['numeric' => 'يجب أن يكون :attribute :min على الأقل.', 'string' => 'يجب أن يكون :attribute :min أحرف على الأقل.'],
    'not_in' => 'قيمة :attribute غير مقبولة.',
    'numeric' => 'يجب أن يكون :attribute رقماً.',
    'required' => 'حقل :attribute مطلوب.',
    'required_if' => 'حقل :attribute مطلوب عندما يكون :other :value.',
    'string' => 'يجب أن يكون :attribute نصاً.',
    'unique' => ':attribute مستخدم مسبقاً.',

    'date_format' => 'يجب كتابة :attribute بالصيغة YYYY-MM-DD، مثل 2026-03-25.',

    'regex' => 'صيغة :attribute غير صحيحة.',
    'required_without' => 'حقل :attribute مطلوب إذا لم يُدخل :values.',
    'password' => ['letters' => 'يجب أن تحتوي :attribute على حرف واحد على الأقل.', 'numbers' => 'يجب أن تحتوي :attribute على رقم واحد على الأقل.'],

    'custom' => ['visit_time' => ['date_format' => 'يجب كتابة :attribute بالصيغة HH:MM، مثل 09:30.']],

    'attributes' => [
        'locale' => 'اللغة', 'from' => 'تاريخ البداية', 'to' => 'تاريخ النهاية', 'facility' => 'المرفق', 'department' => 'القسم', 'age_group' => 'الفئة العمرية',
    ] + (require __DIR__.'/ui.php')['fields'],
];
