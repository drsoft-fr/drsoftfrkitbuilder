<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Definition\Factory;

use drsoftfrkitbuilder;
use PrestaShop\PrestaShop\Core\Grid\Action\ModalOptions;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\RowActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\LinkRowAction;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\SubmitRowAction;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\BooleanColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DateTimeColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\IdentifierColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractFilterableGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShopBundle\Form\Admin\Type\SearchAndResetType;
use PrestaShopBundle\Form\Admin\Type\YesAndNoChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * Columns, filters and row actions of the models grid (specification §9.1).
 */
final class KitModelGridDefinitionFactory extends AbstractFilterableGridDefinitionFactory
{
    public const GRID_ID = 'drsoft_fr_kit_builder_model';

    protected function getId(): string
    {
        return self::GRID_ID;
    }

    protected function getName(): string
    {
        return $this->translate('Kit models');
    }

    protected function getColumns(): ColumnCollection
    {
        return (new ColumnCollection())
            ->add((new IdentifierColumn('id'))
                ->setName($this->trans('ID', [], 'Admin.Global'))
                ->setOptions(['identifier_field' => 'id']))
            ->add((new DataColumn('name'))
                ->setName($this->trans('Name', [], 'Admin.Global'))
                ->setOptions(['field' => 'name']))
            ->add((new DataColumn('kits'))
                ->setName($this->translate('Kits'))
                ->setOptions(['field' => 'kits']))
            ->add((new DataColumn('revision'))
                ->setName($this->translate('Revision'))
                ->setOptions(['field' => 'revision']))
            ->add((new BooleanColumn('active'))
                ->setName($this->translate('Active'))
                ->setOptions([
                    'field' => 'active',
                    'true_name' => $this->trans('Yes', [], 'Admin.Global'),
                    'false_name' => $this->trans('No', [], 'Admin.Global'),
                ]))
            ->add((new DateTimeColumn('date_upd'))
                ->setName($this->translate('Last change'))
                ->setOptions(['field' => 'date_upd', 'format' => 'Y-m-d H:i']))
            ->add((new ActionColumn('actions'))
                ->setName($this->trans('Actions', [], 'Admin.Global'))
                ->setOptions(['actions' => $this->rowActions()]));
    }

    protected function getFilters(): FilterCollection
    {
        return (new FilterCollection())
            ->add((new Filter('id', IntegerType::class))
                ->setTypeOptions(['required' => false])
                ->setAssociatedColumn('id'))
            ->add((new Filter('name', TextType::class))
                ->setTypeOptions(['required' => false])
                ->setAssociatedColumn('name'))
            ->add((new Filter('active', YesAndNoChoiceType::class))
                ->setAssociatedColumn('active'))
            ->add((new Filter('actions', SearchAndResetType::class))
                ->setTypeOptions([
                    'reset_route' => 'admin_common_reset_search_by_filter_id',
                    'reset_route_params' => ['filterId' => self::GRID_ID],
                    'redirect_route' => 'admin_drsoft_fr_kit_builder_model_index',
                ])
                ->setAssociatedColumn('actions'));
    }

    private function rowActions(): RowActionCollection
    {
        return (new RowActionCollection())
            ->add((new LinkRowAction('edit'))
                ->setName($this->trans('Edit', [], 'Admin.Actions'))
                ->setIcon('edit')
                ->setOptions([
                    'route' => 'admin_drsoft_fr_kit_builder_model_edit',
                    'route_param_name' => 'id',
                    'route_param_field' => 'id',
                    'clickable_row' => true,
                ]))
            ->add((new LinkRowAction('export'))
                ->setName($this->trans('Export', [], 'Admin.Actions'))
                ->setIcon('cloud_download')
                ->setOptions([
                    'route' => 'admin_drsoft_fr_kit_builder_model_export',
                    'route_param_name' => 'id',
                    'route_param_field' => 'id',
                ]))
            // The next two write: they are submitted with POST, never opened with a link.
            ->add((new SubmitRowAction('duplicate'))
                ->setName($this->trans('Duplicate', [], 'Admin.Actions'))
                ->setIcon('content_copy')
                ->setOptions([
                    'route' => 'admin_drsoft_fr_kit_builder_model_duplicate',
                    'route_param_name' => 'id',
                    'route_param_field' => 'id',
                ]))
            ->add((new SubmitRowAction('delete'))
                ->setName($this->trans('Delete', [], 'Admin.Actions'))
                ->setIcon('delete')
                ->setOptions([
                    'route' => 'admin_drsoft_fr_kit_builder_model_delete',
                    'route_param_name' => 'id',
                    'route_param_field' => 'id',
                    'confirm_message' => $this->translate('Delete this kit model and all its revisions? This cannot be undone.'),
                    'modal_options' => new ModalOptions([
                        'title' => $this->translate('Delete a kit model'),
                        'confirm_button_label' => $this->trans('Delete', [], 'Admin.Actions'),
                        'confirm_button_class' => 'btn-danger',
                        'close_button_label' => $this->trans('Cancel', [], 'Admin.Actions'),
                    ]),
                ]));
    }

    private function translate(string $message): string
    {
        return $this->trans($message, [], drsoftfrkitbuilder::TRANSLATION_DOMAIN);
    }
}
