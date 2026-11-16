<?php
/**
 * Slushie - No-Spend Streak card (user story #77, frontend).
 *
 * The card's HTML only, shared so any page can show the streak.
 * frontend/no-spend-streak.js fills it in from api/no_spend_streak.php.
 * Any page that includes this partial must also load
 * frontend/no-spend-streak.css and frontend/no-spend-streak.js.
 */
?>
            <!-- No-Spend Streak (user story #77). Filled in by frontend/no-spend-streak.js. -->
            <section class="card streak" id="no-spend-streak" data-owner="77" tabindex="0" role="button" aria-labelledby="streak-title streak-count" aria-describedby="streak-sass" aria-busy="true">
              <h2 class="streak-label" id="streak-title">No-Spend Streak</h2>
              <div class="streak-body">
                <svg class="streak-cup" viewBox="0 0 80 112" aria-hidden="true" focusable="false">
                  <defs>
                    <clipPath id="streak-cup-body"><path d="M13 50h54l-6 52a8 8 0 0 1-8 7H27a8 8 0 0 1-8-7Z"/></clipPath>
                    <clipPath id="streak-cup-dome"><path d="M13 44a27 30 0 0 1 54 0Z"/></clipPath>
                  </defs>
                  <line class="straw" x1="34" y1="100" x2="48" y2="2"/>
                  <g clip-path="url(#streak-cup-body)">
                    <g class="slush-level">
                      <rect class="slush" x="0" y="50" width="80" height="80"/>
                      <path class="slush" d="M0 50q6.5-5 13 0t13 0 13 0 13 0 13 0 13 0v6H0Z"/>
                      <circle class="fleck" cx="24" cy="60" r="2.4"/><circle class="fleck" cx="40" cy="70" r="2"/>
                      <circle class="fleck" cx="54" cy="60" r="2.6"/><circle class="fleck" cx="32" cy="80" r="1.8"/>
                    </g>
                  </g>
                  <g class="slush-dome" clip-path="url(#streak-cup-dome)">
                    <path class="slush" d="M16 46c0-9 6-14 11-12 2-7 10-9 13-4 4-5 12-3 13 4 5-1 10 4 10 12Z"/>
                    <circle class="fleck" cx="30" cy="40" r="2"/><circle class="fleck" cx="46" cy="36" r="2.3"/>
                  </g>
                  <path class="cup" d="M13 44a27 30 0 0 1 22-29.4M47 15a27 30 0 0 1 20 29"/>
                  <path class="cup" d="M13 50h54l-6 52a8 8 0 0 1-8 7H27a8 8 0 0 1-8-7Z"/>
                  <rect class="lid" x="8" y="43" width="64" height="8" rx="4"/>
                  <line class="straw" x1="40.5" y1="52" x2="48" y2="2"/>
                </svg>
                <div class="streak-main">
                  <p class="streak-count" id="streak-count"><span class="streak-num" id="streak-days">-</span><span class="streak-unit" id="streak-unit">days</span></p>
                  <p class="streak-sass" id="streak-sass" aria-live="polite">Loading...</p>
                </div>
              </div>
              <div class="streak-foot">
                <div class="streak-week" id="streak-week" role="img" aria-label="Last 7 days"></div>
              </div>
            </section>
