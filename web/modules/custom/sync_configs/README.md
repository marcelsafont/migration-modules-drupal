# Paragraphs Configs Module

This custom Drupal 10 module provides Drush commands for managing paragraphs configurations.

## Installation

1. Place this module in the `web/modules/custom/` directory
2. Enable the module: `drush en paragraphs_configs`

## Usage

The module provides the `paragraphs:config` (alias: `paragraphsConfig` or `pc`) Drush command with the following actions:

### List Paragraphs Configurations
```bash
drush paragraphs:config list
drush paragraphsConfig list
drush pc list
```

### Export Paragraphs Configurations
```bash
# Export as table (default)
drush paragraphs:config export

# Export as JSON
drush paragraphs:config export --format=json

# Export as YAML
drush paragraphs:config export --format=yaml
```

### Import Paragraphs Configurations
```bash
drush paragraphs:config import
```

## Options

- `--format`: Output format (table, json, yaml) - default: table

## Dependencies

- Drupal Core 10+
- Paragraphs module (for actual paragraph type management)

## Features

- List all paragraph types with their status
- Export paragraph configurations in multiple formats
- Framework for importing paragraph configurations
- Multiple command aliases for convenience