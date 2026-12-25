<?php

// الصيغ تبدأ بـ «حقل» أو «قيمة» حتى يتطابق التذكير والتأنيث مع أي اسم حقل (الكمية، التكلفة، المبلغ…).
return [
    'accepted' => 'يجب قبول :attribute.',
    'array' => 'حقل :attribute غير صالح.',
    'before_or_equal' => 'حقل :attribute يجب أن يكون اليوم أو قبله.',
    'boolean' => 'قيمة :attribute غير صالحة.',
    'confirmed' => 'تأكيد :attribute غير مطابق.',
    'current_password' => 'كلمة المرور الحالية غير صحيحة.',
    'date' => 'قيمة :attribute ليست تاريخاً صحيحاً.',
    'date_format' => 'قيمة :attribute ليست تاريخاً صحيحاً.',
    'decimal' => 'حقل :attribute يجب أن يكون رقماً بخانتين عشريتين على الأكثر.',
    'exists' => 'قيمة :attribute المختارة غير موجودة.',
    'gt' => [
        'numeric' => 'حقل :attribute يجب أن يكون أكبر من :value.',
    ],
    'in' => 'قيمة :attribute المختارة غير صالحة.',
    'integer' => 'حقل :attribute يجب أن يكون رقماً صحيحاً.',
    'max' => [
        'array' => 'حقل :attribute يجب ألا يحتوي على أكثر من :max عنصر.',
        'numeric' => 'حقل :attribute يجب ألا يتجاوز :max.',
        'string' => 'حقل :attribute يجب ألا يتجاوز :max حرفاً.',
    ],
    'min' => [
        'array' => 'حقل :attribute يجب أن يحتوي على :min عنصر على الأقل.',
        'numeric' => 'حقل :attribute يجب ألا يقل عن :min.',
        'string' => 'حقل :attribute يجب ألا يقل عن :min أحرف.',
    ],
    'numeric' => 'حقل :attribute يجب أن يكون رقماً.',
    'regex' => 'صيغة :attribute غير صالحة.',
    'required' => 'حقل :attribute مطلوب.',
    'string' => 'حقل :attribute يجب أن يكون نصاً.',
    'unique' => 'قيمة :attribute مستخدمة من قبل.',
    'uuid' => 'قيمة :attribute غير صالحة.',

    'attributes' => [
        'username' => 'اسم المستخدم',
        'password' => 'كلمة المرور',
        'name' => 'الاسم',
    ],
];
