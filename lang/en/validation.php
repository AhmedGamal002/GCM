<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => 'The :attribute field must be accepted.',
    'accepted_if' => 'The :attribute field must be accepted when :other is :value.',
    'active_url' => 'The :attribute field must be a valid URL.',
    'after' => 'The :attribute field must be a date after :date.',
    'after_or_equal' => 'The :attribute field must be a date after or equal to :date.',
    'alpha' => 'The :attribute field must only contain letters.',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes, and underscores.',
    'alpha_num' => 'The :attribute field must only contain letters and numbers.',
    'array' => 'The :attribute field must be an array.',
    'ascii' => 'The :attribute field must only contain single-byte alphanumeric characters and symbols.',
    'before' => 'The :attribute field must be a date before :date.',
    'before_or_equal' => 'The :attribute field must be a date before or equal to :date.',
    'between' => [
        'array' => 'The :attribute field must have between :min and :max items.',
        'file' => 'The :attribute field must be between :min and :max kilobytes.',
        'numeric' => 'The :attribute field must be between :min and :max.',
        'string' => 'The :attribute field must be between :min and :max characters.',
    ],
    'boolean' => 'The :attribute field must be true or false.',
    'confirmed' => 'The :attribute field confirmation does not match.',
    'current_password' => 'The password is incorrect.',
    'date' => 'The :attribute field must be a valid date.',
    'date_equals' => 'The :attribute field must be a date equal to :date.',
    'date_format' => 'The :attribute field must match the format :format.',
    'decimal' => 'The :attribute field must have :decimal decimal places.',
    'declined' => 'The :attribute field must be declined.',
    'declined_if' => 'The :attribute field must be declined when :other is :value.',
    'different' => 'The :attribute field and :other must be different.',
    'digits' => 'The :attribute field must be :digits digits.',
    'digits_between' => 'The :attribute field must be between :min and :max digits.',
    'dimensions' => 'The :attribute field has invalid image dimensions.',
    'distinct' => 'The :attribute field has a duplicate value.',
    'doesnt_end_with' => 'The :attribute field must not end with one of the following: :values.',
    'doesnt_start_with' => 'The :attribute field must not start with one of the following: :values.',
    'email' => 'The :attribute field must be a valid email address.',
    'ends_with' => 'The :attribute field must end with one of the following: :values.',
    'enum' => 'The selected :attribute is invalid.',
    'exists' => 'The selected :attribute is invalid.',
    'file' => 'The :attribute field must be a file.',
    'filled' => 'The :attribute field must have a value.',
    'gt' => [
        'array' => 'The :attribute field must have more than :value items.',
        'file' => 'The :attribute field must be greater than :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than :value.',
        'string' => 'The :attribute field must be greater than :value characters.',
    ],
    'gte' => [
        'array' => 'The :attribute field must have :value items or more.',
        'file' => 'The :attribute field must be greater than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be greater than or equal to :value.',
        'string' => 'The :attribute field must be greater than or equal to :value characters.',
    ],
    'image' => 'The :attribute field must be an image.',
    'in' => 'The selected :attribute is invalid.',
    'in_array' => 'The :attribute field must exist in :other.',
    'integer' => 'The :attribute field must be an integer.',
    'ip' => 'The :attribute field must be a valid IP address.',
    'ipv4' => 'The :attribute field must be a valid IPv4 address.',
    'ipv6' => 'The :attribute field must be a valid IPv6 address.',
    'json' => 'The :attribute field must be a valid JSON string.',
    'lowercase' => 'The :attribute field must be lowercase.',
    'lt' => [
        'array' => 'The :attribute field must have less than :value items.',
        'file' => 'The :attribute field must be less than :value kilobytes.',
        'numeric' => 'The :attribute field must be less than :value.',
        'string' => 'The :attribute field must be less than :value characters.',
    ],
    'lte' => [
        'array' => 'The :attribute field must not have more than :value items.',
        'file' => 'The :attribute field must be less than or equal to :value kilobytes.',
        'numeric' => 'The :attribute field must be less than or equal to :value.',
        'string' => 'The :attribute field must be less than or equal to :value characters.',
    ],
    'mac_address' => 'The :attribute field must be a valid MAC address.',
    'max' => [
        'array' => 'The :attribute field must not have more than :max items.',
        'file' => 'The :attribute field must not be greater than :max kilobytes.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'string' => 'The :attribute field must not be greater than :max characters.',
    ],
    'max_digits' => 'The :attribute field must not have more than :max digits.',
    'mimes' => 'The :attribute field must be a file of type: :values.',
    'mimetypes' => 'The :attribute field must be a file of type: :values.',
    'min' => [
        'array' => 'The :attribute field must have at least :min items.',
        'file' => 'The :attribute field must be at least :min kilobytes.',
        'numeric' => 'The :attribute field must be at least :min.',
        'string' => 'The :attribute field must be at least :min characters.',
    ],
    'min_digits' => 'The :attribute field must have at least :min digits.',
    'missing' => 'The :attribute field must be missing.',
    'missing_if' => 'The :attribute field must be missing when :other is :value.',
    'missing_unless' => 'The :attribute field must be missing unless :other is :value.',
    'missing_with' => 'The :attribute field must be missing when :values is present.',
    'missing_with_all' => 'The :attribute field must be missing when :values are present.',
    'multiple_of' => 'The :attribute field must be a multiple of :value.',
    'not_in' => 'The selected :attribute is invalid.',
    'not_regex' => 'The :attribute field format is invalid.',
    'numeric' => 'The :attribute field must be a number.',
    'password' => [
        'letters' => 'The :attribute field must contain at least one letter.',
        'mixed' => 'The :attribute field must contain at least one uppercase and one lowercase letter.',
        'numbers' => 'The :attribute field must contain at least one number.',
        'symbols' => 'The :attribute field must contain at least one symbol.',
        'uncompromised' => 'The given :attribute has appeared in a data leak. Please choose a different :attribute.',
    ],
    'present' => 'The :attribute field must be present.',
    'prohibited' => 'The :attribute field is prohibited.',
    'prohibited_if' => 'The :attribute field is prohibited when :other is :value.',
    'prohibited_unless' => 'The :attribute field is prohibited unless :other is in :values.',
    'prohibits' => 'The :attribute field prohibits :other from being present.',
    'regex' => 'The :attribute field format is invalid.',
    'required' => 'The :attribute field is required.',
    'required_array_keys' => 'The :attribute field must contain entries for: :values.',
    'required_if' => 'The :attribute field is required when :other is :value.',
    'required_if_accepted' => 'The :attribute field is required when :other is accepted.',
    'required_unless' => 'The :attribute field is required unless :other is in :values.',
    'required_with' => 'The :attribute field is required when :values is present.',
    'required_with_all' => 'The :attribute field is required when :values are present.',
    'required_without' => 'The :attribute field is required when :values is not present.',
    'required_without_all' => 'The :attribute field is required when none of :values are present.',
    'same' => 'The :attribute field must match :other.',
    'size' => [
        'array' => 'The :attribute field must contain :size items.',
        'file' => 'The :attribute field must be :size kilobytes.',
        'numeric' => 'The :attribute field must be :size.',
        'string' => 'The :attribute field must be :size characters.',
    ],
    'starts_with' => 'The :attribute field must start with one of the following: :values.',
    'string' => 'The :attribute field must be a string.',
    'timezone' => 'The :attribute field must be a valid timezone.',
    'unique' => 'The :attribute has already been taken.',
    'uploaded' => 'The :attribute failed to upload.',
    'uppercase' => 'The :attribute field must be uppercase.',
    'url' => 'The :attribute field must be a valid URL.',
    'ulid' => 'The :attribute field must be a valid ULID.',
    'uuid' => 'The :attribute field must be a valid UUID.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap our attribute placeholder
    | with something more reader friendly such as "E-Mail Address" instead
    | of "email". This simply helps us make our message more expressive.
    |
    */

    // Field names as the forms label them (otherwise "company id", "project ids", ...).
    'attributes' => [
        'name_ar' => 'Arabic name',
        'name_en' => 'English name',
        'phone' => 'mobile number',
        'password_confirmation' => 'password confirmation',
        'company_id' => 'company',
        'project_ids' => 'projects',
        'projects_scope' => 'projects',
        'contractor_id' => 'contractor',
        'representative_id' => 'representative account',
        'additional_data' => 'additional data',
        'operational_status' => 'operational status',
        'asset_type' => 'asset type',
        'applies_to' => 'applies to',
        'capacity_cbm' => 'capacity (CBM)',
        'capacity_ton' => 'capacity (TON)',
        'environmental_service' => 'environmental service',
        'has_embedded_container' => 'embedded container',
        'vehicle_category_id' => 'vehicle type',
        'vehicle_category_ids' => 'vehicle types',
        'compatible_vehicle_category_ids' => 'compatible vehicle types',
        'default_vehicle_id' => 'default vehicle',
        'plate_letters' => 'plate letters',
        'plate_numbers' => 'plate numbers',
        'residence_number' => 'residence number',
        'residence_valid_to' => 'residence expiry date',
        'license_number' => 'driving license number',
        'license_valid_to' => 'driving license expiry date',
        'operational_license_number' => 'operational license number',
        'operational_license_valid_to' => 'operational license expiry date',
        'insurance_number' => 'insurance number',
        'insurance_valid_to' => 'insurance expiry date',
        'area_name' => 'area name',
        'permit_number' => 'permit number',
        'valid_to' => 'expiry date',
        'location_url' => 'map link',
        'operational_region' => 'operational region',
        'contract_number' => 'contract number',
        'cr_number' => 'commercial registration number',
        'tax_number' => 'tax registration number',
        'host' => 'mail server',
        'port' => 'port',
        'encryption' => 'encryption',
        'username' => 'mailbox username',
        'from_address' => 'sender e-mail',
        'from_name' => 'sender name',
        'test_to' => 'recipient e-mail',
        'driver_expiry_warning_days' => 'driver documents warning period',
        'vehicle_expiry_warning_days' => 'vehicle documents warning period',
        'paper_number' => 'PO number',
        'starts_on' => 'start date',
        'ends_on' => 'end date',
        'region' => 'operational region',
        'attachment' => 'attachment',
        'services' => 'services',
        'services.*.main_service_id' => 'main service',
        'services.*.quota_method' => 'quota calculation method',
        'services.*.max_trips' => 'maximum number of trips',
        'services.*.trip_cost' => 'trip cost',
        'services.*.ancillary_cost_per_trip' => 'ancillary services cost per trip',
        'services.*.alert_percent' => 'expiry alert percentage',
        // Trips (part 7.1)
        'trip_at' => 'date and time',
        'trip_id' => 'trip',
        'project_id' => 'project',
        'driver_id' => 'driver',
        'vehicle_id' => 'vehicle',
        'going_asset_id' => 'going container / tank',
        'returning_asset_id' => 'returning container / tank',
        'main_service_id' => 'main service',
        'sub_service_id' => 'sub-service',
        'intermediate_facility_id' => 'intermediate facility',
        'requires_client_approval' => 'needs the client\'s approval',
        'requires_purchase_order' => 'needs a PO',
        'purchase_order_id' => 'purchase order',
        'trip_cost' => 'trip cost',
        'ancillary_cost' => 'ancillary services cost',
        'quantity_ton' => 'quantity (tonnes)',
        'quantity_cbm' => 'quantity (m³)',
        'delivery_note_number' => 'delivery note number',
        'delivery_note' => 'delivery note',
        'waste_manifest_number' => 'waste manifest number',
        'waste_manifest' => 'waste manifest',
        'recycle_receipt_number' => 'recycle receipt number',
        'recycle_receipt' => 'recycle receipt',
        'live_photo' => 'live photo from the site',
        'other_attachment' => 'other attachment',
        'client_approver_id' => 'default client trip approver',
        'gcm_approver_id' => 'default GCM trip approver',
        'client_signature' => 'client\'s signature',
        'client_stamp' => 'client\'s stamp',
        'client_signer_name' => 'signer\'s name',
        'gcm_signature' => 'signature',
        'reason' => 'reason',
    ],

];
