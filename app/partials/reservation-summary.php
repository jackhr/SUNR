<?php
/**
 * The price summary box beside each booking step and on the confirmation page.
 * @var array $summary from summary_for_session() or summary_for_order() in app/data/reservations.php
 */
?>
<div id="reservation-summary">

<?php if ($summary['changeButton']) { ?>
        <span class="change-car-btn continue-btn">Change?</span>
    <?php } ?>

    <h5><?= e($summary['name']) ?></h5>
    <h6><?= e($summary['type']) ?></h6>

    <div class="car summary">
        <?php if ($summary['image'] !== null) { ?>
            <img src="<?= e($summary['image']) ?>" alt="">
        <?php } else { ?>
            <div>+</div>
            <div>
                <span>Find a vehicle</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512"><!--!Font Awesome Free 6.5.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2024 Fonticons, Inc.-->
                    <path d="M438.6 278.6c12.5-12.5 12.5-32.8 0-45.3l-160-160c-12.5-12.5-32.8-12.5-45.3 0s-12.5 32.8 0 45.3L338.8 224 32 224c-17.7 0-32 14.3-32 32s14.3 32 32 32l306.7 0L233.4 393.4c-12.5 12.5-12.5 32.8 0 45.3s32.8 12.5 45.3 0l160-160z" />
                </svg>
            </div>
        <?php } ?>
    </div>

    <div class="rate summary">
        <h6>Rate</h6>
        <?php if ($summary['rate'] !== null) { $rate = $summary['rate']; ?>
            <table>
                <thead>
                    <tr>
                        <th>Day(s)</th>
                        <th>Rate</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= e($rate['days']) ?></td>
                        <td><?= e($rate['rate']) ?><?php if ($rate['discounted']) { ?><div class="discount-tool-tip">i<div><span>Fixed price:</span><span><b>2</b> days or more: <b><?= e($rate['rate']) ?></b></span></div></div><?php } ?></td>
                        <td><?= e($rate['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td colspan="2">Rental Subtotal</td>
                        <td><?= e($rate['subtotal']) ?></td>
                    </tr>
                </tbody>
            </table>
        <?php } else { ?>
            <div>
                <span>--</span>
                <span>--</span>
                <span>--</span>
            </div>
        <?php } ?>
    </div>

    <div class="add-ons summary">
        <h6>Add-ons</h6>
        <?php if ($summary['addOns'] !== null) { ?>
            <table>
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Rate</th>
                        <th>subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($summary['addOns']['rows'] as $row) { ?>
                        <tr data-id="<?= e($row['id']) ?>">
                            <td><?= e($row['line']) ?></td>
                            <td><?= e($row['rate']) ?></td>
                            <td><?= e($row['subtotal']) ?></td>
                        </tr>
                    <?php } ?>
                    <tr>
                        <td>Add-ons Subtotal</td>
                        <td></td>
                        <td><?= e(price_string($summary['addOns']['subtotal'])) ?></td>
                    </tr>
                </tbody>
            </table>
        <?php } else { ?>
            <div>
                <span>--</span>
                <span>--</span>
                <span>--</span>
            </div>
        <?php } ?>
    </div>

    <div class="estimated-total">
        <span>Estimated Total</span>
        <span><?= e($summary['total']) ?></span>
    </div>

</div>
