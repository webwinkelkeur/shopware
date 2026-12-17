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

        $order = $this->getOrder($this->getTransitionCriteria($event->getTransition()), $event);
        $order_event = new OrderStateMachineStateChangeEvent(
            $event->getStateEventName(),
            $order,
            $event->getContext(),
        );
        if (!$this->invitationService->shouldSendInvitationForState($order_event)) {
            return;
        }

        $order = $this->getOrder($this->getInvitationCriteria($order->getId()), $event);
        $this->invitationService->sendInvitation($order, $order_event);
    }

    /**
     * @throws OrderException
     */
    private function getOrder(Criteria $criteria, StateMachineStateChangeEvent $event): OrderEntity {
        /** @var OrderEntity|null $order */
        $order = $this->orderRepository->search($criteria, $event->getContext())->first();
        if ($order === null) {
            throw OrderException::orderNotFound($event->getTransition()->getEntityId());
        }

        return $order;
    }

    private function getTransitionCriteria(Transition $transition): Criteria {
        if ($transition->getEntityName() === OrderDeliveryDefinition::ENTITY_NAME) {
            $order_criteria = new Criteria();
            $order_criteria->addFilter(new EqualsFilter('deliveries.id', $transition->getEntityId()));
            return $order_criteria;
        }

        return new Criteria([$transition->getEntityId()]);
    }

    private function getInvitationCriteria(string $order_id): Criteria {
        $order_criteria = new Criteria([$order_id]);
        $order_criteria->addAssociation('orderCustomer.customer');
        $order_criteria->addAssociation('language.locale');
        $order_criteria->addAssociation('lineItems.product.cover');
        return $order_criteria;
    }
}
