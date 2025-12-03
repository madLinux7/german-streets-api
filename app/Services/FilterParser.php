<?php

class FilterParser {
    /**
     * Parse filters from request parameters
     * Supports both legacy single field approach and new JSON filters approach
     *
     * @param array $params GET request parameters
     * @return array Array of filter conditions
     * @throws InvalidArgumentException
     */
    public function parseFromRequest(array $params): array
    {
        $filters = $params['filters'] ?? '';

        if (!empty($filters)) {
            return $this->parseJsonFilters($filters);
        }

        return $this->parseLegacyFilters($params);
    }

    /**
     * Parse JSON filters format
     *
     * @param string $filtersJson JSON string of filters
     * @return array Array of filter conditions
     * @throws InvalidArgumentException
     */
    private function parseJsonFilters(string $filtersJson): array
    {
        $decodedFilters = json_decode($filtersJson, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException("Invalid JSON in filters parameter");
        }

        if (!is_array($decodedFilters)) {
            throw new InvalidArgumentException("Filters must be an array");
        }

        $filterConditions = [];

        foreach ($decodedFilters as $index => $filter) {
            if (!is_array($filter) || !isset($filter['field'], $filter['operator'], $filter['value'])) {
                throw new InvalidArgumentException("Invalid filter format at index {$index}. Required: field, operator, value");
            }

            if (empty($filter['value'])) {
                throw new InvalidArgumentException("Empty value in filter at index {$index}");
            }

            $filterConditions[] = [
                'field' => $filter['field'],
                'operator' => $filter['operator'],
                'value' => $filter['value']
            ];
        }

        return $filterConditions;
    }

    /**
     * Parse legacy single field filter format
     *
     * @param array $params GET request parameters
     * @return array Array with single filter condition
     * @throws InvalidArgumentException
     */
    private function parseLegacyFilters(array $params): array
    {
        $field = $params['field'] ?? 'street_name';
        $operator = $params['operator'] ?? 'contains';
        $value = $params['value'] ?? '';

        if (empty($value)) {
            throw new InvalidArgumentException("value_required");
        }

        return [[
            'field' => $field,
            'operator' => $operator,
            'value' => $value
        ]];
    }
}