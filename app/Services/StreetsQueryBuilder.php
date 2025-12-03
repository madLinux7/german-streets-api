<?php

class StreetsQueryBuilder {
    private const FIELD_MAPPING = [
        'street_name' => 's.street_name',
        'city_name' => 'c.city_name',
        'zip_code' => 'c.zip_code',
        'regional_key' => 'c.regional_key',
        'borough_name' => 'b.borough_name'
    ];

    /**
     * Build SQL query with parameters for searching streets
     *
     * @param array $filters Array of filter conditions
     * @param string $logic Logic operator (AND/OR)
     * @param int $limit Result limit
     * @param int $offset Result offset
     * @param string $select Comma-separated list of fields to return
     * @return array Array containing 'sql', 'count_sql', and 'params'
     */
    public function build(array $filters, string $logic, int $limit, int $offset, string $select = ''): array
    {
        $whereClauses = [];
        $params = [];

        // Build WHERE clauses for each filter condition
        foreach ($filters as $index => $filter) {
            $whereClause = $this->buildWhereClause($filter, $index);
            $whereClauses[] = $whereClause['clause'];
            $params[$whereClause['param_key']] = $whereClause['param_value'];
        }

        // Combine WHERE clauses with AND/OR logic
        $whereClause = $this->combineWhereClauses($whereClauses, $logic);

        // Build base query with JOINs
        $baseQuery = $this->getBaseQuery();

        // Handle field selection
        $selectFields = $this->buildSelectFields($select);

        // Build final queries
        $sql = "SELECT {$selectFields} {$baseQuery} WHERE {$whereClause} LIMIT {$limit} OFFSET {$offset}";
        $countSql = "SELECT COUNT(DISTINCT s.id) {$baseQuery} WHERE {$whereClause}";

        return [
            'sql' => $sql,
            'count_sql' => $countSql,
            'params' => $params
        ];
    }

    /**
     * Build a WHERE clause for a single filter condition
     *
     * @param array $filter Filter condition
     * @param int $index Filter index for parameter naming
     * @return array Array with 'clause', 'param_key', and 'param_value'
     */
    private function buildWhereClause(array $filter, int $index): array
    {
        $field = $filter['field'];
        $operator = $filter['operator'];
        $value = $filter['value'];

        $dbField = self::FIELD_MAPPING[$field] ?? $field;
        $paramKey = ":value{$index}";

        switch ($operator) {
            case 'contains':
                return [
                    'clause' => "{$dbField} ILIKE {$paramKey}",
                    'param_key' => $paramKey,
                    'param_value' => "%{$value}%"
                ];

            case 'contains_not':
                return [
                    'clause' => "{$dbField} NOT ILIKE {$paramKey}",
                    'param_key' => $paramKey,
                    'param_value' => "%{$value}%"
                ];

            case 'equals':
                return [
                    'clause' => "LOWER({$dbField}) = LOWER({$paramKey})",
                    'param_key' => $paramKey,
                    'param_value' => $value
                ];

            case 'equals_not':
                return [
                    'clause' => "LOWER({$dbField}) != LOWER({$paramKey})",
                    'param_key' => $paramKey,
                    'param_value' => $value
                ];

            case 'starts_with':
                return [
                    'clause' => "{$dbField} ILIKE {$paramKey}",
                    'param_key' => $paramKey,
                    'param_value' => "{$value}%"
                ];

            case 'ends_with':
                return [
                    'clause' => "{$dbField} ILIKE {$paramKey}",
                    'param_key' => $paramKey,
                    'param_value' => "%{$value}"
                ];

            default:
                throw new InvalidArgumentException("Unsupported operator: {$operator}");
        }
    }

    /**
     * Combine multiple WHERE clauses with logic operator
     *
     * @param array $whereClauses Array of WHERE clause strings
     * @param string $logic Logic operator (AND/OR)
     * @return string Combined WHERE clause
     */
    private function combineWhereClauses(array $whereClauses, string $logic): string
    {
        if (empty($whereClauses)) {
            return '1=1'; // Always true condition
        }

        if (count($whereClauses) === 1) {
            return $whereClauses[0];
        }

        return '(' . implode(" {$logic} ", $whereClauses) . ')';
    }

    /**
     * Get base query with JOINs
     *
     * @return string Base query SQL
     */
    private function getBaseQuery(): string
    {
        return "
            FROM streets s
            INNER JOIN cities c ON s.city_id = c.id
            LEFT JOIN borough b ON s.borough_id = b.id
        ";
    }

    /**
     * Build SELECT fields clause
     *
     * @param string $fields Comma-separated list of requested fields
     * @return string SELECT fields SQL
     */
    private function buildSelectFields(string $fields): string
    {
        if (empty($fields)) {
            // Return all fields
            return implode(', ', self::FIELD_MAPPING);
        }

        // Parse requested fields and filter valid ones
        $requestedFields = array_map('trim', explode(',', $fields));
        $validFields = [];

        foreach ($requestedFields as $requestedField) {
            if (array_key_exists($requestedField, self::FIELD_MAPPING)) {
                $validFields[] = self::FIELD_MAPPING[$requestedField];
            }
        }

        // If no valid fields found, return all fields
        if (empty($validFields)) {
            return implode(', ', self::FIELD_MAPPING);
        }

        return implode(', ', $validFields);
    }
}