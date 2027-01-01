<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\Infrastructure\Grid\QueryBuilder;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use DrSoftFr\Module\KitBuilder\Infrastructure\Persistence\TableNames;
use PrestaShop\PrestaShop\Core\Grid\Query\DoctrineQueryBuilderInterface;
use PrestaShop\PrestaShop\Core\Grid\Search\SearchCriteriaInterface;

/**
 * Rows of the kits grid (specification §9.3).
 */
final class KitQueryBuilder implements DoctrineQueryBuilderInterface
{
    /**
     * The sort column comes from the URL: only these names reach the query.
     */
    private const SORTABLE = ['id_product', 'product_name', 'model_name', 'combinations', 'status', 'last_sync_date'];

    public function __construct(
        private readonly Connection $connection,
        private readonly string $databasePrefix,
        private readonly int $languageId
    ) {
    }

    public function getSearchQueryBuilder(SearchCriteriaInterface $searchCriteria): QueryBuilder
    {
        $orderBy = in_array($searchCriteria->getOrderBy(), self::SORTABLE, true) ? $searchCriteria->getOrderBy() : 'id_product';
        $orderWay = 'desc' === strtolower((string) $searchCriteria->getOrderWay()) ? 'DESC' : 'ASC';

        $builder = $this->filtered($searchCriteria)
            ->select('k.id_product AS id_product, pl.name AS product_name, m.name AS model_name')
            ->addSelect('k.parameters, k.status AS status, k.last_sync_date AS last_sync_date')
            ->addSelect(sprintf(
                '(SELECT COUNT(*) FROM %sproduct_attribute pa WHERE pa.id_product = k.id_product) AS combinations',
                $this->databasePrefix
            ))
            ->orderBy($orderBy, $orderWay)
            ->setFirstResult((int) $searchCriteria->getOffset());

        if ('id_product' !== $orderBy) {
            // Equal values must not move from one page to another.
            $builder->addOrderBy('k.id_product', 'ASC');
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
        // LEFT JOIN: a kit whose product was deleted stays in the list, to be detached.
        $builder = $this->connection->createQueryBuilder()
            ->from($this->databasePrefix . TableNames::KIT, 'k')
            ->innerJoin('k', $this->databasePrefix . TableNames::MODEL, 'm', 'm.id = k.id_model')
            ->leftJoin('k', $this->databasePrefix . 'product', 'p', 'p.id_product = k.id_product')
            ->leftJoin(
                'p',
                $this->databasePrefix . 'product_lang',
                'pl',
                'pl.id_product = p.id_product AND pl.id_shop = p.id_shop_default AND pl.id_lang = :language'
            )
            ->setParameter('language', $this->languageId);

        foreach ($searchCriteria->getFilters() as $name => $value) {
            if (!is_scalar($value) || '' === $value) {
                continue;
            }

            if ('id_product' === $name) {
                $builder->andWhere('k.id_product = :id_product')->setParameter('id_product', (int) $value);
            } elseif ('status' === $name) {
                $builder->andWhere('k.status = :status')->setParameter('status', (string) $value);
            } elseif ('product_name' === $name) {
                // Not LIKE: % and _ are ordinary characters here.
                $builder->andWhere('INSTR(pl.name, :product_name) > 0')->setParameter('product_name', (string) $value);
            } elseif ('model_name' === $name) {
                $builder->andWhere('INSTR(m.name, :model_name) > 0')->setParameter('model_name', (string) $value);
            }
        }

        return $builder;
    }
}
