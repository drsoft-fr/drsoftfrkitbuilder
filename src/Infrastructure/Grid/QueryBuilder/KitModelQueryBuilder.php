<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Grid\QueryBuilder;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineQueryBuilderInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

/**
 * Rows of the models grid (specification §9.1).
 */
final class KitModelQueryBuilder implements DoctrineQueryBuilderInterface
{
    /**
     * The sort column comes from the URL: only these names reach the query.
     */
    private const SORTABLE = ['id', 'name', 'kits', 'revision', 'active', 'date_upd'];

    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix
    ) {
    }

    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $orderBy = in_array($searchCriteria->getOrderBy(), self::SORTABLE, true) ? $searchCriteria->getOrderBy() : 'id';
        $orderWay = 'desc' === strtolower((string) $searchCriteria->getOrderWay()) ? 'DESC' : 'ASC';

        $builder = $this->filtered($searchCriteria)
            ->select('m.id, m.name, m.active, m.date_upd')
            ->addSelect(sprintf(
                '(SELECT COUNT(*) FROM %s k WHERE k.id_model = m.id) AS kits',
                $this->databasePrefix . TableNames::KIT
            ))
            ->addSelect(sprintf(
                '(SELECT MAX(r.revision) FROM %s r WHERE r.id_model = m.id) AS revision',
                $this->databasePrefix . TableNames::MODEL_REVISION
            ))
            ->orderBy($orderBy, $orderWay)
            ->setFirstResult((int) $searchCriteria->getOffset());

        if ('id' !== $orderBy) {
            // Equal values must not move from one page to another.
            $builder->addOrderBy('id', 'ASC');
        }

        if (null !== $searchCriteria->getLimit()) {
            $builder->setMaxResults((int) $searchCriteria->getLimit());
        }

        return $builder;
    }

    public function getCountQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        return $this->filtered($searchCriteria)->select('COUNT(*)');
    }

    private function filtered(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $builder = $this->connection->createQueryBuilder()->from($this->databasePrefix . TableNames::MODEL, 'm');

        foreach ($searchCriteria->getFilters() as $name => $value) {
            if (!is_scalar($value) || '' === $value) {
                continue;
            }

            if ('id' === $name || 'active' === $name) {
                $builder->andWhere("m.$name = :$name")->setParameter($name, (int) $value);
            } elseif ('name' === $name) {
                // Not LIKE: % and _ are ordinary characters here.
                $builder->andWhere('INSTR(m.name, :name) > 0')->setParameter('name', (string) $value);
            }
        }

        return $builder;
    }
}
