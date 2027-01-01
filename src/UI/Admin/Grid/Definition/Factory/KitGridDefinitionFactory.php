<?php

declare(strict_types=1);

namespace DrSoftFr\Module\KitBuilder\UI\Admin\Grid\Definition\Factory;

use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\KitPresenter;
use drsoftfrkitbuilder;
use PrestaShop\PrestaShop\Core\Grid\Action\ModalOptions;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\RowActionCollection;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\LinkRowAction;
use PrestaShop\PrestaShop\Core\Grid\Action\Row\Type\SubmitRowAction;
use PrestaShop\PrestaShop\Core\Grid\Column\ColumnCollection;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ActionColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\ColorColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\DateTimeColumn;
use PrestaShop\PrestaShop\Core\Grid\Column\Type\Common\IdentifierColumn;
use PrestaShop\PrestaShop\Core\Grid\Definition\Factory\AbstractFilterableGridDefinitionFactory;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use PrestaShop\PrestaShop\Core\Grid\Filter\FilterCollection;
use PrestaShop\PrestaShop\Core\Hook\HookDispatcherInterface;
use PrestaShopBundle\Form\Admin\Type\SearchAndResetType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

/**
 * Columns, filters and row actions of the kits grid (specification §9.3).
 */
final class KitGridDefinitionFactory extends AbstractFilterableGridDefinitionFactory
{
    public const GRID_ID = 'drsoft_fr_kit_builder_kit';

    public function __construct(HookDispatcherInterface $hookDispatcher, private readonly KitPresenter $presenter)
    {
        parent::__construct($hookDispatcher);
    }

    protected function getId(): string
    {
        return self::GRID_ID;
    }

    protected function getName(): string
    {
        return $this->translate('Kits');
    }

    protected function getColumns(): ColumnCollection
    {
        return (new ColumnCollection())
            ->add((new IdentifierColumn('id_product'))
                ->setName($this->translate('Product ID'))
                ->setOptions(['identifier_field' => 'id_product']))
            ->add((new DataColumn('product_name'))
                ->setName($this->translate('Product'))
                ->setOptions(['field' => 'product_name']))
            ->add((new DataColumn('model_name'))
                ->setName($this->translate('Kit model'))
                ->setOptions(['field' => 'model_name']))
            ->add((new DataColumn('parameters'))
                ->setName($this->translate('Parameters'))
                ->setOptions(['field' => 'parameters', 'sortable' => false]))
            ->add((new DataColumn('combinations'))
                ->setName($this->translate('Combinations'))
                ->setOptions(['field' => 'combinations']))
            ->add((new ColorColumn('status'))
                ->setName($this->translate('Status'))
                ->setOptions(['field' => 'status', 'color_field' => 'status_color']))
            ->add((new DateTimeColumn('last_sync_date'))
                ->setName($this->translate('Last sync'))
                ->setOptions(['field' => 'last_sync_date', 'format' => 'Y-m-d H:i']))
            ->add((new ActionColumn('actions'))
                ->setName($this->trans('Actions', [], 'Admin.Global'))
                ->setOptions(['actions' => $this->rowActions()]));
    }

    protected function getFilters(): FilterCollection
    {
        return (new FilterCollection())
            ->add((new Filter('id_product', IntegerType::class))
                ->setTypeOptions(['required' => false])
                ->setAssociatedColumn('id_product'))
            ->add((new Filter('product_name', TextType::class))
                ->setTypeOptions(['required' => false])
                ->setAssociatedColumn('product_name'))
            ->add((new Filter('model_name', TextType::class))
                ->setTypeOptions(['required' => false])
                ->setAssociatedColumn('model_name'))
            ->add((new Filter('status', ChoiceType::class))
                ->setTypeOptions([
                    'required' => false,
                    'choices' => $this->presenter->statusChoices(),
                    'choice_translation_domain' => false,
                    'placeholder' => $this->trans('All', [], 'Admin.Global'),
                ])
                ->setAssociatedColumn('status'))
            ->add((new Filter('actions', SearchAndResetType::class))
                ->setTypeOptions([
                    'reset_route' => 'admin_common_reset_search_by_filter_id',
                    'reset_route_params' => ['filterId' => self::GRID_ID],
                    'redirect_route' => 'admin_drsoft_fr_kit_builder_kit_index',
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
                    'route' => 'admin_drsoft_fr_kit_builder_kit_edit',
                    'route_param_name' => 'productId',
                    'route_param_field' => 'id_product',
                    'clickable_row' => true,
                ]))
            ->add((new SubmitRowAction('detach'))
                ->setName($this->translate('Detach'))
                ->setIcon('link_off')
                ->setOptions([
                    'route' => 'admin_drsoft_fr_kit_builder_kit_detach',
                    'route_param_name' => 'productId',
                    'route_param_field' => 'id_product',
                    'confirm_message' => $this->translate('The kit builder will no longer manage this product and will forget its parameters. The product and its combinations stay as they are.'),
                    'modal_options' => new ModalOptions([
                        'title' => $this->translate('Detach a product'),
                        'confirm_button_label' => $this->translate('Detach'),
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
