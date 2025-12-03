<?php

class FilterValidator {
    private const ALLOWED_FIELDS = [
        'street_name',
        'city_name',
        'zip_code',
        'regional_key',
        'borough_name'
    ];

    private const ALLOWED_OPERATORS = [
        'contains',
        'contains_not',
        'equals',
        'equals_not',
        'starts_with',
        'ends_with'
    ];

    private const MAX_PARAM_LENGTH = 255;

    /**
     * Validate an array of filter conditions
     *
     * @param array $filters Array of filter conditions
     * @throws InvalidArgumentException
     */
    public function validate(array $filters): void
    {
        foreach ($filters as $index => $filter) {
            $this->validateFilter($filter, $index);
        }
    }

    /**
     * Validate a single filter condition
     *
     * @param array $filter Filter condition with field, operator, value
     * @param int $index Filter index for error messages
     * @throws InvalidArgumentException
     */
    private function validateFilter(array $filter, int $index): void
    {
        // Validate parameter lengths
        $params = [
            'field' => $filter['field'],
            'operator' => $filter['operator'],
            'value' => $filter['value']
        ];

        foreach ($params as $paramName => $paramValue) {
            if (strlen($paramValue) > self::MAX_PARAM_LENGTH) {
                throw new InvalidArgumentException(
                    "Parameter '{$paramName}' exceeds " . self::MAX_PARAM_LENGTH . " character limit in filter {$index}"
                );
            }
        }

        // Validate field
        if (!in_array($filter['field'], self::ALLOWED_FIELDS)) {
            throw new InvalidArgumentException(
                "Invalid field '{$filter['field']}' in filter {$index}. Allowed fields: " . implode(', ', self::ALLOWED_FIELDS)
            );
        }

        // Validate operator
        if (!in_array($filter['operator'], self::ALLOWED_OPERATORS)) {
            throw new InvalidArgumentException(
                "Invalid operator '{$filter['operator']}' in filter {$index}. Allowed operators: " . implode(', ', self::ALLOWED_OPERATORS)
            );
        }
    }

    /**
     * Validate logic parameter
     *
     * @param string $logic Logic operator (AND/OR)
     * @throws InvalidArgumentException
     */
    public function validateLogic(string $logic): void
    {
        if (!in_array($logic, ['AND', 'OR'])) {
            throw new InvalidArgumentException("Invalid logic parameter. Allowed values: AND, OR");
        }
    }

    /**
     * Get allowed fields
     *
     * @return array
     */
    public function getAllowedFields(): array
    {
        return self::ALLOWED_FIELDS;
    }
}