# Documentation

## Using the libraries

1. [Getting started](getting-started.md): map a class, then save and load objects
2. [Mapping classes](mapping.md): fields, types, embedded objects and references
3. [Working with objects](objects.md): the object manager, writing, transactions and errors
4. [Adapters and queries](adapters.md): in memory, MongoDB, SQL and REST
5. [References between stores](references-between-stores.md): link objects that live in different places
6. [Writing an adapter](custom-adapters.md): for other places to store records

Each package has a README of its own, with its requirements and details:
[`metadata`](../packages/metadata/README.md), [`storage`](../packages/storage/README.md),
[`storage-mongodb`](../packages/storage-mongodb/README.md), [`storage-dbal`](../packages/storage-dbal/README.md) and
[`storage-rest`](../packages/storage-rest/README.md).

## Design

These describe why the libraries are built as they are. They are plans, not a guide to using them.

- [Storage plan](storage-plan.md)
- [Database-agnostic mapping plan](database-agnostic-plan.md)
