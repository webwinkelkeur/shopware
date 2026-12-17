<?php

namespace Valued\Shopware\Listener;

use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Order\OrderException;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\System\StateMachine\Event\StateMachineStateChangeEvent;
use Shopware\Core\System\StateMachine\Transition;
use Valued\Shopware\Service\InvitationService;

class OrderListener {
    /**
     * @var InvitationService
     */
    private InvitationService $invitationService;

    /**
     * @var EntityRepository
     */
    private EntityRepository $orderRepository;

    public function __construct(
        EntityRepository $order_repository,
        InvitationService $invitation_service
    ) {
        $this->orderRepository = $order_repository;
        $this->invitationService = $invitation_service;
    }

    /**
     * Receives every transition of the order and delivery state machines, so shop specific statuses are covered too.
     */
    public function onStateChanged(StateMachineStateChangeEvent $event): void {
        if ($event->getTransitionSide() !== StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER) {
            return;
        }

        $order = $this->getOrder($event);
        $order_event = new OrderStateMachineStateChangeEvent(
            $event->getStateEventName(),
            $order,
            $event->getContext(),
        );
        if (!$this->invitationService->shouldSendInvitationForState($order_event)) {
            return;
        }
        $this->invitationService->sendInvitation($order, $order_event);
    }

    /**
     * @throws OrderException
     */
    private function getOrder(StateMachineStateChangeEvent $event): OrderEntity {
        $transition = $event->getTransition();
        /** @var OrderEntity|null $order */
        $order = $this->orderRepository->search($this->getOrderCriteria($transition), $event->getContext())->first();
        if ($order === null) {
            throw OrderException::orderNotFound($transition->getEntityId());
        }

        return $order;
    }

    private function getOrderCriteria(Transition $transition): Criteria {
        if ($transition->getEntityName() === OrderDeliveryDefinition::ENTITY_NAME) {
            $order_criteria = new Criteria();
            $order_criteria->addFilter(new EqualsFilter('deliveries.id', $transition->getEntityId()));
        } else {
            $order_criteria = new Criteria([$transition->getEntityId()]);
        }
        $order_criteria->addAssociation('orderCustomer.customer');
        $order_criteria->addAssociation('language.locale');
        $order_criteria->addAssociation('lineItems.product.cover');
        return $order_criteria;
    }
}
